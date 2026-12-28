<?php

/**
 * Called by setup.bat. Prepares PHP, the database and the web server.
 * Safe to run again, for example after an update. Exit 2 = php.ini was changed, run me once more.
 */
$root = dirname(__DIR__);
$xampp = rtrim($argv[1] ?? 'C:/xampp', '/\\');
$port = 8080;

function say(string $s): void { echo $s, PHP_EOL; }
function stop(string $s): never { echo PHP_EOL, 'STOPPED: ', $s, PHP_EOL; exit(1); }

if (PHP_VERSION_ID < 80100 || PHP_VERSION_ID >= 80400) {
    stop('This needs PHP 8.1 (8.2 and 8.3 also work). Found '.PHP_VERSION.'.');
}
say('PHP '.PHP_VERSION);

// 1. PHP extensions. XAMPP ships them, but some are switched off.
$need = ['gd', 'zip', 'mbstring', 'pdo_mysql', 'fileinfo', 'openssl'];
$missing = array_filter($need, fn ($e) => ! extension_loaded($e));
if ($missing) {
    $ini = php_ini_loaded_file();
    if (! $ini || ! is_writable($ini)) {
        stop('Switch on these PHP extensions in php.ini: '.implode(', ', $missing));
    }
    $text = file_get_contents($ini);
    copy($ini, $ini.'.before-cloth');
    foreach ($missing as $e) {
        $text = preg_replace('/^\s*;\s*(extension\s*=\s*"?(?:php_)?'.$e.'(?:\.dll)?"?)\s*$/mi', '$1', $text, 1, $n);
        $n || $text .= PHP_EOL."extension=$e".PHP_EOL;
    }
    file_put_contents($ini, $text);
    if (getenv('CLOTH_SECOND_RUN')) {
        stop('These PHP extensions could not be loaded: '.implode(', ', $missing));
    }
    say('Switched on in php.ini: '.implode(', ', $missing));
    exit(2);
}

// 2. Settings file
if (! is_file("$root/.env")) {
    copy("$root/.env.example", "$root/.env");
    say('Settings file made.');
}
foreach (['bootstrap/cache', 'storage/app', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $d) {
    is_dir("$root/$d") || mkdir("$root/$d", 0775, true);
}
foreach (glob("$root/bootstrap/cache/*.php") as $f) {
    unlink($f);
}
$env = [];
foreach (file("$root/.env", FILE_IGNORE_NEW_LINES) as $line) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) {
        $env[$m[1]] = trim($m[2], '"');
    }
}

// 3. Database
if (($env['DB_CONNECTION'] ?? '') === 'mysql') {
    if (! preg_match('/^\w+$/', $env['DB_DATABASE'])) {
        stop('The database name in .env may use only letters, numbers and _.');
    }
    try {
        $db = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']}", $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        $db->exec("CREATE DATABASE IF NOT EXISTS `{$env['DB_DATABASE']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        stop('MySQL did not answer. Start MySQL in the XAMPP Control Panel and run this again. ('.$e->getMessage().')');
    }
    say('Database ready: '.$env['DB_DATABASE']);
}

function artisan(string $cmd): void
{
    global $root;
    passthru('"'.PHP_BINARY.'" "'.$root.'/artisan" '.$cmd, $code);
    $code === 0 || stop("The step \"$cmd\" failed.");
}
($env['APP_KEY'] ?? '') === '' && artisan('key:generate --force');
if (isset($db)) {
    $has = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?');
    $has->execute([$env['DB_DATABASE'], 'stock_movements']);
    if ($has->fetchColumn()) {
        say('Existing data found. Making a backup before the update...');
        artisan('cloth:backup before-update');
    }
}
artisan('migrate --force');
artisan('db:seed --force');
artisan('view:clear');

// 4. Web server: only the "public" folder is served, on its own port.
$conf = "$xampp/apache/conf/httpd.conf";
if (is_file($conf)) {
    $public = str_replace('\\', '/', realpath("$root/public"));
    file_put_contents("$xampp/apache/conf/extra/httpd-cloth.conf", <<<CONF
    Listen $port
    <VirtualHost *:$port>
        DocumentRoot "$public"
        <Directory "$public">
            Options -Indexes +FollowSymLinks
            AllowOverride All
            Require all granted
        </Directory>
    </VirtualHost>

    CONF);
    $text = file_get_contents($conf);
    if (! str_contains($text, 'httpd-cloth.conf')) {
        copy($conf, $conf.'.before-cloth');
        file_put_contents($conf, rtrim($text).PHP_EOL.PHP_EOL.'# Cloth Distribution'.PHP_EOL.'Include conf/extra/httpd-cloth.conf'.PHP_EOL);
    }
    say("Web server set to port $port.");
} else {
    say("Apache settings were not found in $xampp. Point your web server at $root/public yourself.");
}
say('');
say('DONE.');
