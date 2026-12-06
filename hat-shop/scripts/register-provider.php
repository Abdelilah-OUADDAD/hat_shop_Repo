<?php

// Registers App\Providers\ShopServiceProvider in bootstrap/providers.php (idempotent).
$file = '/var/www/html/bootstrap/providers.php';
$source = file_get_contents($file);

if (str_contains($source, 'ShopServiceProvider')) {
    echo "ShopServiceProvider already registered\n";
    exit(0);
}

$end = strrpos($source, '];');
if ($end === false) {
    fwrite(STDERR, "Could not find the end of the providers array in {$file}. Add App\\Providers\\ShopServiceProvider::class manually.\n");
    exit(1);
}

file_put_contents($file, substr($source, 0, $end).'    App\\Providers\\ShopServiceProvider::class,'."\n".substr($source, $end));
echo "ShopServiceProvider registered\n";
