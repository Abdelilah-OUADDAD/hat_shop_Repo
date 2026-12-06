<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Enums\ReleaseReason;
use App\Modules\Inventory\Enums\ReservationStatus;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Exceptions\ReservationExpiredException;
use App\Modules\Inventory\Exceptions\ReservationNotActiveException;
use App\Modules\Inventory\Models\InventoryLevel;
use App\Modules\Inventory\Models\InventoryReservation;
use App\Support\DatabaseClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stock accounting (see README "Inventory model"):
 *   reserve   : reserved += q                    (available -= q)
 *   release   : reserved -= q                    (available += q)
 *   convert   : on_hand -= q AND reserved -= q   (available unchanged: nothing is counted twice)
 *
 * LOCK ORDER, identical in every method (this is what prevents deadlocks):
 *   1) inventory_levels rows, ordered by variant_id   2) inventory_reservations rows   3) sessions / orders
 *
 * Every method runs in ONE short transaction: no emails, HTTP calls or queue work happen inside it.
 * Deadlocks / serialization failures are retried by DB::transaction (3 attempts).
 */
final class StockReservationService
{
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly DatabaseClock $clock,
        private readonly InventoryLedger $ledger,
    ) {}

    /**
     * Reserve every line atomically, or nothing at all.
     * The checkout session row must already exist (created by the checkout workflow).
     *
     * @param  array<int, int>  $lines  variantId => quantity
     * @return Collection<int, InventoryReservation>
     *
     * @throws InsufficientStockException
     */
    public function reserve(string $checkoutSessionId, array $lines, ?CarbonImmutable $expiresAt = null): Collection
    {
        $lines = $this->normalize($lines);

        try {
            return DB::transaction(function () use ($checkoutSessionId, $lines, $expiresAt): Collection {
                $now = $this->clock->now();
                $expiresAt ??= $now->addMinutes((int) config('shop.reservation_ttl_minutes'));
                $variantIds = array_keys($lines);

                $levels = $this->lockLevels($variantIds);       // step 1: lock, deterministic order
                $sellable = ProductVariant::query()->sellable()->whereIn('id', $variantIds)->pluck('id')->all();

                $shortages = [];                                // step 2: verify while the locks are held
                foreach ($lines as $variantId => $quantity) {
                    $available = in_array($variantId, $sellable, true) ? ($levels->get($variantId)?->available ?? 0) : 0;
                    if ($available < $quantity) {
                        $shortages[$variantId] = ['requested' => $quantity, 'available' => max(0, $available)];
                    }
                }
                if ($shortages !== []) {
                    throw new InsufficientStockException($shortages);
                }

                $reservations = new Collection;                 // step 3: write
                foreach ($lines as $variantId => $quantity) {
                    $reservation = InventoryReservation::create([
                        'checkout_session_id' => $checkoutSessionId,
                        'variant_id' => $variantId,
                        'quantity' => $quantity,
                        'status' => ReservationStatus::Active->value,
                        'expires_at' => $expiresAt,
                    ]);
                    $level = $levels->get($variantId);
                    $level->reserved += $quantity;
                    $level->save();
                    $this->ledger->record($level, MovementType::ReservationCreated, 0, $quantity, reservationId: $reservation->id);
                    $reservations->push($reservation);
                }

                return $reservations;
            }, self::ATTEMPTS);
        } catch (QueryException $e) {
            // Backstop: the CHECK (reserved <= on_hand) fired, meaning the verification above was bypassed.
            if (str_contains($e->getMessage(), 'inventory_levels_reserved_lte_on_hand')) {
                throw new InsufficientStockException(array_map(fn (int $q): array => ['requested' => $q, 'available' => 0], $lines));
            }
            throw $e;
        }
    }

    /**
     * Convert a session's active reservations into committed deductions (order placed).
     * Strict policy: a hold that has expired but not yet been swept is NOT honoured.
     *
     * @throws ReservationNotActiveException|ReservationExpiredException
     */
    public function convertSession(string $checkoutSessionId, int $orderId): void
    {
        DB::transaction(function () use ($checkoutSessionId, $orderId): void {
            $now = $this->clock->now();
            [$levels, $reservations] = $this->lockSession($checkoutSessionId);

            if ($reservations->isEmpty()) {
                throw new ReservationNotActiveException($checkoutSessionId);
            }
            foreach ($reservations as $reservation) {       // all-or-nothing validation under lock
                if ($reservation->status !== ReservationStatus::Active) {
                    throw new ReservationNotActiveException($checkoutSessionId);
                }
                if ($reservation->expires_at <= $now) {
                    throw new ReservationExpiredException($checkoutSessionId);
                }
            }

            foreach ($reservations as $reservation) {
                $updated = InventoryReservation::query()
                    ->whereKey($reservation->id)
                    ->where('status', ReservationStatus::Active->value)  // never converted twice
                    ->update(['status' => ReservationStatus::Converted->value, 'order_id' => $orderId, 'converted_at' => $now, 'updated_at' => $now]);
                if ($updated !== 1) {
                    throw new ReservationNotActiveException($checkoutSessionId);
                }
                $level = $levels->get($reservation->variant_id);
                $level->on_hand -= $reservation->quantity;
                $level->reserved -= $reservation->quantity;
                $level->save();
                $this->ledger->record($level, MovementType::ReservationConverted, -$reservation->quantity, -$reservation->quantity, reservationId: $reservation->id, orderId: $orderId);
            }
        }, self::ATTEMPTS);
    }

    /**
     * Release a session's active reservations (checkout cancelled or replaced). Idempotent: returns how
     * many reservations were released, 0 if there was nothing left to release.
     */
    public function releaseSession(string $checkoutSessionId, ReleaseReason $reason = ReleaseReason::Cancelled): int
    {
        return $this->releaseWhere($checkoutSessionId, $reason, onlyDue: false);
    }

    /** Release only reservations whose hold has really expired. Safe to run from many workers at once. */
    public function expireSession(string $checkoutSessionId): int
    {
        return $this->releaseWhere($checkoutSessionId, ReleaseReason::Expired, onlyDue: true);
    }

    private function releaseWhere(string $checkoutSessionId, ReleaseReason $reason, bool $onlyDue): int
    {
        return DB::transaction(function () use ($checkoutSessionId, $reason, $onlyDue): int {
            $now = $this->clock->now();
            [$levels, $reservations] = $this->lockSession($checkoutSessionId);
            $released = 0;

            foreach ($reservations as $reservation) {
                // State is re-validated here, while holding the locks: a second worker finds it already released.
                if ($reservation->status !== ReservationStatus::Active) {
                    continue;
                }
                if ($onlyDue && $reservation->expires_at > $now) {
                    continue;
                }
                $updated = InventoryReservation::query()
                    ->whereKey($reservation->id)
                    ->where('status', ReservationStatus::Active->value)       // guard: never released twice
                    ->update([
                        'status' => ($onlyDue ? ReservationStatus::Expired : ReservationStatus::Released)->value,
                        'released_at' => $now,
                        'release_reason' => $reason->value,
                        'updated_at' => $now,
                    ]);
                if ($updated !== 1) {
                    continue;
                }
                $level = $levels->get($reservation->variant_id);
                $level->reserved -= $reservation->quantity;
                $level->save();
                $this->ledger->record($level, MovementType::ReservationReleased, 0, -$reservation->quantity, reservationId: $reservation->id, reason: $reason->value);
                $released++;
            }

            return $released;
        }, self::ATTEMPTS);
    }

    /**
     * Locks levels (by variant id) THEN the session's reservations, following the global lock order.
     *
     * @return array{0: Collection<int, InventoryLevel>, 1: Collection<int, InventoryReservation>}
     */
    private function lockSession(string $checkoutSessionId): array
    {
        $variantIds = InventoryReservation::query()
            ->where('checkout_session_id', $checkoutSessionId)
            ->pluck('variant_id')->unique()->sort()->values()->all();   // unlocked read: only to learn which rows to lock

        $levels = $this->lockLevels($variantIds);
        $reservations = InventoryReservation::query()
            ->where('checkout_session_id', $checkoutSessionId)
            ->orderBy('id')->lockForUpdate()->get();                    // now lock + re-read the real state

        return [$levels, $reservations];
    }

    /** @param list<int> $variantIds */
    private function lockLevels(array $variantIds): Collection
    {
        return InventoryLevel::query()
            ->whereIn('variant_id', $variantIds)
            ->orderBy('variant_id')          // deterministic order: two checkouts can never lock in a cycle
            ->lockForUpdate()
            ->get()
            ->keyBy('variant_id');
    }

    /**
     * @param  array<int, int>  $lines
     * @return array<int, int> sorted by variant id
     */
    private function normalize(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('At least one line is required.');
        }
        foreach ($lines as $variantId => $quantity) {
            if (! is_int($variantId) || ! is_int($quantity) || $quantity < 1) {
                throw new InvalidArgumentException('Lines must be [int variantId => int quantity >= 1].');
            }
        }
        ksort($lines);

        return $lines;
    }
}
