#!/usr/bin/env python3
"""
Verifies the PostgreSQL schema and the inventory locking algorithm against a REAL PostgreSQL server,
using independent connections (separate OS processes) for the concurrency scenarios.

It mirrors, statement by statement, what the PHP services do:
  lock inventory_levels ORDER BY variant_id FOR UPDATE -> verify -> write reservations/counters/movements.

Usage:  DB_DSN="host=localhost dbname=hats_verify user=hats password=hats" python3 postgres_checks.py
WARNING: drops and recreates the public schema of that database. Use a throwaway database only.
"""
import glob, os, sys, multiprocessing as mp, uuid
import psycopg2
from psycopg2 import errors

DSN = os.environ.get("DB_DSN", "host=localhost dbname=hats_verify user=hats password=hats")
SQL_DIR = os.path.join(os.path.dirname(__file__), "..", "overlay", "database", "sql")
passed, failed = [], []

def conn():
    c = psycopg2.connect(DSN); c.autocommit = False; return c

def check(name, ok, detail=""):
    (passed if ok else failed).append(name)
    print(("PASS  " if ok else "FAIL  ") + name + (f"  [{detail}]" if detail and not ok else ""))

def reset_schema():
    c = conn(); cur = c.cursor()
    assert "verify" in DSN or "test" in DSN, "refusing to wipe a database that is not clearly a verification/test one"
    cur.execute("DROP SCHEMA public CASCADE; CREATE SCHEMA public;")
    cur.execute("CREATE TABLE users (id bigserial primary key, name varchar(255) not null, email varchar(255) not null unique,"
                " password varchar(255) not null default 'x', created_at timestamptz, updated_at timestamptz)")
    for f in sorted(glob.glob(os.path.join(SQL_DIR, "*.up.sql"))):
        cur.execute(open(f).read())
    c.commit(); c.close()

def seed(stocks):
    """one category/product/color; one variant per entry in `stocks` (on_hand). returns variant ids"""
    c = conn(); cur = c.cursor()
    cur.execute("INSERT INTO categories (slug,name) VALUES (%s,'{\"fr\":\"x\"}') RETURNING id", ("c" + uuid.uuid4().hex[:8],))
    cat = cur.fetchone()[0]
    cur.execute("INSERT INTO products (category_id,slug,name,base_price,status,published_at) VALUES (%s,%s,'{\"fr\":\"p\"}',100,'published',now()) RETURNING id",
                (cat, "p" + uuid.uuid4().hex[:8]))
    prod = cur.fetchone()[0]
    cur.execute("INSERT INTO colors (name) VALUES ('{\"fr\":\"noir\"}') RETURNING id"); col = cur.fetchone()[0]
    ids = []
    for i, s in enumerate(stocks):
        cur.execute("INSERT INTO product_variants (product_id,color_id,sku,head_circumference_cm) VALUES (%s,%s,%s,%s) RETURNING id",
                    (prod, col, "SKU-" + uuid.uuid4().hex[:8], 50 + i))
        v = cur.fetchone()[0]; ids.append(v)
        cur.execute("INSERT INTO inventory_levels (variant_id,on_hand) VALUES (%s,%s)", (v, s))
        cur.execute("INSERT INTO inventory_movements (variant_id,type,on_hand_delta,reserved_delta,on_hand_after,reserved_after)"
                    " VALUES (%s,'initial_stock',%s,0,%s,0)", (v, s, s)) if s > 0 else None
    c.commit(); c.close(); return ids

def new_session(cur, ttl_minutes=15):
    cur.execute("INSERT INTO users (name,email) VALUES ('t',%s) ON CONFLICT DO NOTHING", (uuid.uuid4().hex + "@x.test",))
    cur.execute("INSERT INTO carts (guest_token) VALUES (gen_random_uuid()) RETURNING id"); cart = cur.fetchone()[0]
    cur.execute("INSERT INTO checkout_sessions (cart_id,quoted_subtotal,expires_at) VALUES (%s,100,now()+make_interval(mins=>%s)) RETURNING id",
                (cart, ttl_minutes)); return cur.fetchone()[0]

class Insufficient(Exception): pass
class NotActive(Exception): pass
class Expired(Exception): pass

def reserve(cur, session, lines, fail_after_first=False):
    ids = sorted(lines)
    cur.execute("SELECT variant_id,on_hand,reserved,available FROM inventory_levels WHERE variant_id = ANY(%s) ORDER BY variant_id FOR UPDATE", (ids,))
    lv = {r[0]: r for r in cur.fetchall()}
    short = {v: lines[v] for v in ids if v not in lv or lv[v][3] < lines[v]}
    if short: raise Insufficient(short)
    cur.execute("SELECT now()"); now = cur.fetchone()[0]
    for n, v in enumerate(ids):
        q = lines[v]
        cur.execute("INSERT INTO inventory_reservations (checkout_session_id,variant_id,quantity,expires_at) VALUES (%s,%s,%s,now()+interval '15 minutes') RETURNING id", (session, v, q))
        rid = cur.fetchone()[0]
        if fail_after_first and n == 0: raise RuntimeError("injected failure")
        cur.execute("UPDATE inventory_levels SET reserved=reserved+%s, updated_at=now() WHERE variant_id=%s RETURNING on_hand,reserved", (q, v))
        oh, rs = cur.fetchone()
        cur.execute("INSERT INTO inventory_movements (variant_id,type,on_hand_delta,reserved_delta,on_hand_after,reserved_after,reservation_id)"
                    " VALUES (%s,'reservation_created',0,%s,%s,%s,%s)", (v, q, oh, rs, rid))

def reserve_naive_unordered(cur, session, lines):
    """NEGATIVE CONTROL ONLY: locks rows one by one in the caller's order (what NOT to do)."""
    import time
    for v in lines:
        cur.execute("SELECT 1 FROM inventory_levels WHERE variant_id=%s FOR UPDATE", (v,)); time.sleep(0.05)

def release(cur, session, only_expired):
    cur.execute("SELECT variant_id FROM inventory_reservations WHERE checkout_session_id=%s ORDER BY variant_id", (session,))
    vids = [r[0] for r in cur.fetchall()]
    if not vids: return 0
    cur.execute("SELECT variant_id FROM inventory_levels WHERE variant_id=ANY(%s) ORDER BY variant_id FOR UPDATE", (vids,))   # 1) levels
    cur.execute("SELECT id,variant_id,quantity,status,expires_at<=now() FROM inventory_reservations WHERE checkout_session_id=%s ORDER BY id FOR UPDATE", (session,))  # 2) reservations
    n = 0
    for rid, v, q, st, due in cur.fetchall():
        if st != 'active' or (only_expired and not due): continue    # re-validated while holding the locks
        cur.execute("UPDATE inventory_reservations SET status=%s, released_at=now(), release_reason=%s, updated_at=now() WHERE id=%s",
                    ('expired' if only_expired else 'released', 'expired' if only_expired else 'cancelled', rid))
        cur.execute("UPDATE inventory_levels SET reserved=reserved-%s, updated_at=now() WHERE variant_id=%s RETURNING on_hand,reserved", (q, v))
        oh, rs = cur.fetchone()
        cur.execute("INSERT INTO inventory_movements (variant_id,type,on_hand_delta,reserved_delta,on_hand_after,reserved_after,reservation_id,reason)"
                    " VALUES (%s,'reservation_released',0,%s,%s,%s,%s,%s)", (v, -q, oh, rs, rid, 'expired' if only_expired else 'cancelled')); n += 1
    return n

def convert(cur, session, order_id):
    cur.execute("SELECT variant_id FROM inventory_reservations WHERE checkout_session_id=%s ORDER BY variant_id", (session,))
    vids = [r[0] for r in cur.fetchall()]
    cur.execute("SELECT variant_id FROM inventory_levels WHERE variant_id=ANY(%s) ORDER BY variant_id FOR UPDATE", (vids,))
    cur.execute("SELECT id,variant_id,quantity,status,expires_at<=now() FROM inventory_reservations WHERE checkout_session_id=%s ORDER BY id FOR UPDATE", (session,))
    rows = cur.fetchall()
    for rid, v, q, st, due in rows:
        if st != 'active': raise NotActive(rid)
        if due: raise Expired(rid)
    for rid, v, q, st, due in rows:
        cur.execute("UPDATE inventory_reservations SET status='converted', order_id=%s, converted_at=now(), updated_at=now() WHERE id=%s AND status='active'", (order_id, rid))
        if cur.rowcount != 1: raise NotActive(rid)
        cur.execute("UPDATE inventory_levels SET on_hand=on_hand-%s, reserved=reserved-%s, updated_at=now() WHERE variant_id=%s RETURNING on_hand,reserved", (q, q, v))
        oh, rs = cur.fetchone()
        cur.execute("INSERT INTO inventory_movements (variant_id,type,on_hand_delta,reserved_delta,on_hand_after,reserved_after,reservation_id,order_id)"
                    " VALUES (%s,'reservation_converted',%s,%s,%s,%s,%s,%s)", (v, -q, -q, oh, rs, rid, order_id))

def make_order(cur, session, total=100):
    cur.execute("SELECT nextval('order_number_seq')"); n = cur.fetchone()[0]
    cur.execute("""INSERT INTO orders (number,checkout_session_id,customer_name,customer_email,customer_phone,ship_recipient_name,ship_phone,
        ship_city_name,ship_zone_name,ship_address_line,subtotal,shipping_fee,total) VALUES (%s,%s,'a','a@x.test','0612345678','a','0612345678','{}','{}','l',%s,0,%s) RETURNING id""",
        (f"HT-{n}", session, total, total))
    return cur.fetchone()[0]

def run_tx(fn, *a, **k):
    c = conn()
    try:
        cur = c.cursor(); r = fn(cur, *a, **k); c.commit(); return ("ok", r)
    except Exception as e:
        c.rollback(); return (type(e).__name__, str(e).strip().splitlines()[0] if str(e) else "")
    finally: c.close()

def state(variant):
    c = conn(); cur = c.cursor()
    cur.execute("SELECT on_hand,reserved,available FROM inventory_levels WHERE variant_id=%s", (variant,)); lv = cur.fetchone()
    cur.execute("SELECT status,count(*),COALESCE(sum(quantity),0) FROM inventory_reservations WHERE variant_id=%s GROUP BY status", (variant,))
    rs = {r[0]: (r[1], int(r[2])) for r in cur.fetchall()}
    cur.execute("SELECT type,count(*) FROM inventory_movements WHERE variant_id=%s GROUP BY type", (variant,)); mv = dict(cur.fetchall())
    c.close(); return lv, rs, mv

def invariant_ok():
    """reserved counter == sum(active reservations); on_hand == sum of movement deltas."""
    c = conn(); cur = c.cursor()
    cur.execute("""SELECT count(*) FROM inventory_levels l
        WHERE l.reserved <> COALESCE((SELECT sum(quantity) FROM inventory_reservations r WHERE r.variant_id=l.variant_id AND r.status='active'),0)
           OR l.on_hand  <> COALESCE((SELECT sum(on_hand_delta) FROM inventory_movements m WHERE m.variant_id=l.variant_id),0)
           OR l.reserved <> COALESCE((SELECT sum(reserved_delta) FROM inventory_movements m WHERE m.variant_id=l.variant_id),0)""")
    bad = cur.fetchone()[0]; c.close(); return bad == 0

# ---------------------------------------------------------------- workers (separate processes)
def _race_worker(barrier, lines, q):
    c = conn(); cur = c.cursor(); s = new_session(cur); c.commit()
    barrier.wait()
    q.put(run_tx(reserve, s, lines)[0]); c.close()

def _expire_worker(barrier, session, q, mode):
    barrier.wait()
    r = run_tx(release, session, True) if mode == "expire" else run_tx(convert, session, mode)
    q.put((mode if mode == "expire" else "convert", r[0], r[1]))

def _naive_worker(barrier, order, q):
    barrier.wait(); q.put(run_tx(reserve_naive_unordered, None, order)[0])

def race(n, lines_list):
    barrier = mp.Barrier(len(lines_list)); q = mp.Queue()
    ps = [mp.Process(target=_race_worker, args=(barrier, l, q)) for l in lines_list]
    [p.start() for p in ps]; res = [q.get(timeout=60) for _ in ps]; [p.join() for p in ps]; return res

def sql_fails(cur_factory, sql, params=(), expect=None):
    c = conn(); cur = c.cursor()
    try:
        cur_factory(cur); cur.execute(sql, params); c.commit(); return False
    except psycopg2.Error as e:
        c.rollback(); return expect is None or e.pgcode == expect or expect in (e.pgerror or "")
    finally: c.close()

def main():
    reset_schema()
    print("== Constraint checks ==")
    v1, v2 = seed([5, 5])
    def ins(sql, params=(), expect=None): return sql_fails(lambda cur: None, sql, params, expect)
    c = conn(); cur = c.cursor(); cur.execute("SELECT product_id,color_id,sku FROM product_variants WHERE id=%s", (v1,)); pid, col, sku = cur.fetchone(); c.close()
    check("SKU unique (case-insensitive)", ins("INSERT INTO product_variants (product_id,color_id,sku) VALUES (%s,%s,%s)", (pid, col, sku.lower()), "23505"))
    c = conn(); cur = c.cursor(); cur.execute("INSERT INTO product_variants (product_id,color_id,sku,head_circumference_cm) VALUES (%s,%s,'ADJ-1',NULL)", (pid, col)); c.commit(); c.close()
    check("Two 'adjustable' (size NULL) variants of same product+color are rejected", ins("INSERT INTO product_variants (product_id,color_id,sku) VALUES (%s,%s,'ADJ-2')", (pid, col), "23505"))
    check("Variant size must be positive", ins("INSERT INTO product_variants (product_id,color_id,sku,head_circumference_cm) VALUES (%s,%s,'NEG',-3)", (pid, col), "23514"))
    c = conn(); cur = c.cursor()
    cur.execute("INSERT INTO product_images (product_id,disk,path,mime,size_bytes,position,is_primary) VALUES (%s,'public','a.png','image/png',10,0,true)", (pid,)); c.commit(); c.close()
    check("Only one primary image per product", ins("INSERT INTO product_images (product_id,disk,path,mime,size_bytes,position,is_primary) VALUES (%s,'public','b.png','image/png',10,1,true)", (pid,), "23505"))
    check("SVG uploads rejected at database level", ins("INSERT INTO product_images (product_id,disk,path,mime,size_bytes,position) VALUES (%s,'public','c.svg','image/svg+xml',10,2)", (pid,), "23514"))
    check("Stock cannot go negative", ins("UPDATE inventory_levels SET on_hand=-1 WHERE variant_id=%s", (v1,), "23514"))
    check("reserved cannot exceed on_hand (anti-oversell backstop)", ins("UPDATE inventory_levels SET reserved=6 WHERE variant_id=%s", (v1,), "23514"))
    check("Movements are append-only (UPDATE blocked)", ins("UPDATE inventory_movements SET reason='x'"))
    check("Movements are append-only (DELETE blocked)", ins("DELETE FROM inventory_movements"))
    check("Cart needs a user or a guest token", ins("INSERT INTO carts DEFAULT VALUES", (), "23514"))
    c = conn(); cur = c.cursor()
    cur.execute("INSERT INTO users (name,email) VALUES ('ph','ph@x.test') RETURNING id"); uid = cur.fetchone()[0]
    cur.execute("INSERT INTO shipping_zones (name,fee) VALUES ('{}',40) RETURNING id"); zid = cur.fetchone()[0]
    cur.execute("INSERT INTO cities (zone_id,name) VALUES (%s,'{}') RETURNING id", (zid,)); cid = cur.fetchone()[0]
    cur.execute("INSERT INTO customer_addresses (user_id,recipient_name,phone,city_id,address_line) VALUES (%s,'a','+212612345678',%s,'x')", (uid, cid)); c.commit(); c.close()
    check("Valid Moroccan phone (+212...) accepted", True)
    check("Invalid phone number rejected on addresses", ins("INSERT INTO customer_addresses (user_id,recipient_name,phone,city_id,address_line) VALUES (%s,'a','123',%s,'x')", (uid, cid), "23514"))
    c = conn(); cur = c.cursor(); cur.execute("INSERT INTO customer_addresses (user_id,recipient_name,phone,city_id,address_line,is_default) VALUES (%s,'a','0612345678',%s,'x',true)", (uid, cid)); c.commit(); c.close()
    check("Only one default address per user", ins("INSERT INTO customer_addresses (user_id,recipient_name,phone,city_id,address_line,is_default) VALUES (%s,'b','0612345679',%s,'y',true)", (uid, cid), "23505"))
    check("back_in_stock subscription requires a variant", ins("INSERT INTO email_subscriptions (email,type,unsubscribe_token) VALUES ('a@x.test','back_in_stock','t1')", (), "23514"))
    check("new_product subscription must not have a variant", ins("INSERT INTO email_subscriptions (email,type,variant_id,unsubscribe_token) VALUES ('a@x.test','new_product',%s,'t2')", (v1,), "23514"))
    c = conn(); cur = c.cursor(); s = new_session(cur); c.commit()
    check("Order total must equal subtotal + shipping - discount", ins("""INSERT INTO orders (number,checkout_session_id,customer_name,customer_email,customer_phone,ship_recipient_name,ship_phone,ship_city_name,ship_zone_name,ship_address_line,subtotal,shipping_fee,total)
        VALUES ('HT-bad',%s,'a','a@x.test','0612345678','a','0612345678','{}','{}','l',100,20,100)""", (s,), "23514"))
    cur = c.cursor(); oid = make_order(cur, s); c.commit()
    check("Only one order per checkout session (idempotency)", ins("""INSERT INTO orders (number,checkout_session_id,customer_name,customer_email,customer_phone,ship_recipient_name,ship_phone,ship_city_name,ship_zone_name,ship_address_line,subtotal,shipping_fee,total)
        VALUES ('HT-dup',%s,'a','a@x.test','0612345678','a','0612345678','{}','{}','l',100,0,100)""", (s,), "23505"))
    check("Order item line_total must equal unit_price x quantity", ins("INSERT INTO order_items (order_id,product_name,color_name,sku,unit_price,quantity,line_total) VALUES (%s,'{}','{}','S',10,2,25)", (oid,), "23514"))
    check("COD cannot be 'collected' without matching amount", ins("INSERT INTO payments (order_id,amount_due,status) VALUES (%s,100,'collected')", (oid,), "23514"))
    check("Reservation 'converted' requires an order", ins("INSERT INTO inventory_reservations (checkout_session_id,variant_id,quantity,status,expires_at) VALUES (%s,%s,1,'converted',now())", (s, v1), "23514"))
    c.close()

    print("== Inventory logic (single connection) ==")
    a, b = seed([3, 2])
    c = conn(); cur = c.cursor(); s1 = new_session(cur); c.commit(); c.close()
    r = run_tx(reserve, s1, {a: 2, b: 5}); lv_a = state(a)[0]
    check("Insufficient stock on one variant reserves NOTHING (no partial reservation)", r[0] == "Insufficient" and lv_a[1] == 0)
    r = run_tx(reserve, s1, {a: 2, b: 1}); sa = state(a)
    check("Multi-variant reservation succeeds atomically", r[0] == "ok" and sa[0] == (3, 2, 1))
    r = run_tx(reserve, s1, {a: 1})
    check("Reserving the same variant twice in one session is rejected (unique)", r[0] == "UniqueViolation")
    c = conn(); cur = c.cursor(); s2 = new_session(cur); c.commit(); c.close()
    r = run_tx(reserve, s2, {a: 2}); check("Cannot reserve more than 'available' (3 on hand - 2 reserved)", r[0] == "Insufficient")
    c = conn(); cur = c.cursor(); oid = make_order(cur, s1); c.commit(); c.close()
    r = run_tx(convert, s1, oid); sa = state(a)
    check("Conversion: on_hand and reserved both drop, available unchanged", r[0] == "ok" and sa[0] == (1, 0, 1) and sa[1].get('converted') == (1, 2))
    r = run_tx(convert, s1, oid); check("Converting an already-converted reservation is rejected", r[0] == "NotActive")
    check("Counters reconcile with reservations and movements", invariant_ok())
    c = conn(); cur = c.cursor(); s3 = new_session(cur); c.commit(); run_tx(reserve, s3, {b: 1}); c.close()
    r1 = run_tx(release, s3, False); r2 = run_tx(release, s3, False)
    check("Cancel releases stock; releasing twice is a harmless no-op", r1 == ("ok", 1) and r2 == ("ok", 0) and state(b)[0][1] == 0)
    c = conn(); cur = c.cursor(); s4 = new_session(cur, ttl_minutes=-1); c.commit(); c.close()
    c = conn(); cur = c.cursor(); reserve(cur, s4, {b: 1}); cur.execute("UPDATE inventory_reservations SET expires_at=now()-interval '1 minute' WHERE checkout_session_id=%s", (s4,)); c.commit(); c.close()
    check("Expiry only touches reservations that are actually due", run_tx(release, s3, True) == ("ok", 0))
    check("Expired reservation is released", run_tx(release, s4, True) == ("ok", 1) and state(b)[1].get('expired') == (1, 1))
    c = conn(); cur = c.cursor(); s5 = new_session(cur); c.commit(); reserve(cur, s5, {b: 1}); cur.execute("UPDATE inventory_reservations SET expires_at=now()-interval '1 second' WHERE checkout_session_id=%s", (s5,)); c.commit()
    cur.execute("SELECT 1"); oid5 = make_order(cur, s5); c.commit(); c.close()
    check("An expired (not yet swept) reservation cannot be converted", run_tx(convert, s5, oid5)[0] == "Expired")
    check("Counters still reconcile", invariant_ok())

    print("== Real concurrency (separate processes / connections) ==")
    (last,) = seed([1])
    res = race(8, [{last: 1}] * 8)
    st = state(last)
    check("8 customers race for the LAST unit: exactly one wins", res.count("ok") == 1 and res.count("Insufficient") == 7, str(res))
    check("  final state: on_hand=1, reserved=1, one active reservation, one reservation movement", st[0] == (1, 1, 0) and st[1] == {'active': (1, 1)} and st[2].get('reservation_created') == 1, str(st))
    x, y = seed([10, 10])
    res = race(2, [{x: 1, y: 1}, {y: 1, x: 1}] * 4)
    check("Opposite-order multi-variant checkouts never deadlock (deterministic lock order)", res.count("ok") == 8, str(res))
    check("  and counters are exact", state(x)[0] == (10, 8, 2) and state(y)[0] == (10, 8, 2))
    (scarce,) = seed([3]); (plenty,) = seed([100])
    res = race(6, [{scarce: 1, plenty: 1}] * 6)
    ok = res.count("ok")
    check("Mixed scarce+plenty: exactly 3 succeed, failures leave no partial reservation on the plentiful variant",
          ok == 3 and state(scarce)[0][1] == 3 and state(plenty)[0][1] == 3, str(res))
    # negative control: the same opposite-order pattern WITHOUT ordering must be able to deadlock
    nx, ny = seed([10, 10]); dl = 0
    for _ in range(5):
        barrier = mp.Barrier(2); q = mp.Queue()
        ps = [mp.Process(target=_naive_worker, args=(barrier, o, q)) for o in ([nx, ny], [ny, nx])]
        [p.start() for p in ps]; outs = [q.get(timeout=60) for _ in ps]; [p.join() for p in ps]
        dl += sum(1 for o in outs if o == "DeadlockDetected")
    check("Negative control: naive unordered locking DOES deadlock (so the ordered test above is meaningful)", dl > 0, f"deadlocks seen: {dl}")
    # two workers expire the same reservation
    (e,) = seed([5]); c = conn(); cur = c.cursor(); se = new_session(cur); c.commit(); reserve(cur, se, {e: 2})
    cur.execute("UPDATE inventory_reservations SET expires_at=now()-interval '1 minute' WHERE checkout_session_id=%s", (se,)); c.commit(); c.close()
    barrier = mp.Barrier(4); q = mp.Queue()
    ps = [mp.Process(target=_expire_worker, args=(barrier, se, q, "expire")) for _ in range(4)]; [p.start() for p in ps]
    out = [q.get(timeout=60) for _ in ps]; [p.join() for p in ps]
    released = sum(r[2] for r in out if r[1] == "ok")
    check("4 workers expire the same reservation: released exactly once", released == 1 and state(e)[0] == (5, 0, 5) and state(e)[2].get('reservation_released') == 1, str(out))
    # convert vs expire race on the same session
    (g,) = seed([5]); c = conn(); cur = c.cursor(); sg = new_session(cur); c.commit(); reserve(cur, sg, {g: 1}); og = make_order(cur, sg); c.commit()
    cur.execute("UPDATE inventory_reservations SET expires_at=now()-interval '1 second' WHERE checkout_session_id=%s", (sg,)); c.commit(); c.close()
    barrier = mp.Barrier(2); q = mp.Queue()
    ps = [mp.Process(target=_expire_worker, args=(barrier, sg, q, "expire")), mp.Process(target=_expire_worker, args=(barrier, sg, q, og))]
    [p.start() for p in ps]; out = [q.get(timeout=60) for _ in ps]; [p.join() for p in ps]
    final = state(g)
    check("Expiry vs conversion race: never both, never neither", len(final[1]) == 1 and final[0] in {(5, 0, 5)}, str((out, final)))
    # mid-transaction failure
    (m1, m2) = seed([4, 4]); c = conn(); cur = c.cursor(); sm = new_session(cur); c.commit(); c.close()
    r = run_tx(reserve, sm, {m1: 1, m2: 1}, fail_after_first=True)
    check("Failure midway through reservation rolls everything back", r[0] == "RuntimeError" and state(m1) == ((4, 0, 4), {}, {'initial_stock': 1}) and state(m2)[1] == {})
    # real row-lock proof: A holds FOR UPDATE, B must not be able to take the same row
    (lk,) = seed([1]); ca = conn(); cura = ca.cursor(); cura.execute("SELECT * FROM inventory_levels WHERE variant_id=%s FOR UPDATE", (lk,))
    cb = conn(); curb = cb.cursor()
    try:
        curb.execute("SELECT * FROM inventory_levels WHERE variant_id=%s FOR UPDATE NOWAIT", (lk,)); blocked = False
    except errors.LockNotAvailable: blocked = True
    cb.rollback(); cb.close(); ca.rollback(); ca.close()
    check("lockForUpdate-equivalent really blocks a second transaction on the same inventory row", blocked)
    check("Global invariant after all concurrency scenarios", invariant_ok())

    print(f"\n{len(passed)} passed, {len(failed)} failed")
    if failed: print("FAILED:", *failed, sep="\n  "); sys.exit(1)

if __name__ == "__main__":
    main()
