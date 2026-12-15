<?php
/*
 * ACPM Training Hub: browser-based setup for hosting without terminal access.
 *
 * Reached through a small bridge file (deploy/bridge/index.php) placed in the live web folder,
 * e.g. public_html/acpm-setup/. Every action needs the setup key stored in deploy/setup.key
 * (never committed to git). Once the site goes live the tool locks itself (storage/app/setup.lock).
 *
 * Written in PHP 7-compatible syntax so it can still explain the problem when the server runs an
 * older PHP version.
 */

if (! defined('ACPM_BASE')) {
    http_response_code(404);
    exit;
}

@ini_set('display_errors', '0');
@ini_set('memory_limit', '1024M');
@set_time_limit(0);
@ignore_user_abort(true);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$base = rtrim(ACPM_BASE, '/');
$home = dirname($base);
$webRoot = $home.'/public_html';
$lockFile = $base.'/storage/app/setup.lock';
$keyFile = $base.'/deploy/setup.key';
$importDir = $base.'/storage/app/private/imports';

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function page($title, $body)
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    echo '<title>'.h($title).' · ACPM Training Hub setup</title><style>
    :root{--navy:#012D6B;--gold:#A29061;--ink:#12263F;--muted:#4A5A6E;--line:#E3E7ED;--bg:#F6F7F9;--ok:#1E7A4C;--bad:#B42318;--warn:#8A5A00}
    *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 "Segoe UI",Roboto,Helvetica,Arial,sans-serif}
    header{background:var(--navy);color:#fff;padding:18px 24px;border-bottom:4px solid var(--gold)}header b{font-size:18px}header span{opacity:.75;margin-left:10px;font-size:14px}
    main{max-width:860px;margin:28px auto;padding:0 16px}section{background:#fff;border:1px solid var(--line);padding:24px;margin-bottom:20px}
    h1{font-size:24px;margin:0 0 6px}h2{font-size:19px;margin:0 0 12px}p{margin:0 0 12px}.muted{color:var(--muted);font-size:14px}
    label{display:block;font-weight:600;margin:14px 0 6px}input[type=text],input[type=password],input[type=email]{width:100%;padding:10px 12px;border:1px solid #B8C2CF;font:inherit;border-radius:0}
    input[type=file]{font:inherit;margin-top:4px}button{background:var(--navy);color:#fff;border:0;padding:12px 22px;font:inherit;font-weight:600;cursor:pointer;margin-top:16px;border-radius:0}
    button.secondary{background:#fff;color:var(--navy);border:1px solid var(--navy)}button.danger{background:var(--bad)}
    table{width:100%;border-collapse:collapse;font-size:15px}td{padding:7px 8px;border-bottom:1px solid var(--line);vertical-align:top}
    .ok{color:var(--ok);font-weight:700}.bad{color:var(--bad);font-weight:700}.warn{color:var(--warn);font-weight:700}
    .note{border-left:4px solid var(--gold);background:#FBF8F1;padding:12px 14px;margin:12px 0}.error{border-left:4px solid var(--bad);background:#FEF3F2;padding:12px 14px;margin:12px 0}
    .success{border-left:4px solid var(--ok);background:#ECFDF3;padding:12px 14px;margin:12px 0}
    pre{background:#0F1B2D;color:#E6EDF5;padding:14px;overflow:auto;font-size:13px;line-height:1.45;max-height:460px;white-space:pre-wrap}
    ol.steps{padding-left:20px}ol.steps li{margin:4px 0}.done{color:var(--ok)}.cur{font-weight:700}
    </style></head><body><header><b>ACPM Training Hub</b><span>Setup</span></header><main>'.$body.'</main></body></html>';
    exit;
}

function keyField($key)
{
    return '<input type="hidden" name="key" value="'.h($key).'">';
}

function envValue($v)
{
    $v = (string) $v;
    if ($v === '' || preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $v)) {
        return $v;
    }

    return '"'.str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), $v).'"';
}

/** Sets (or adds) KEY=value lines in an .env file's text. */
function envSet($text, array $values)
{
    foreach ($values as $k => $v) {
        $line = $k.'='.envValue($v);
        $pattern = '/^#?\s*'.preg_quote($k, '/').'=.*$/m';
        if (preg_match($pattern, $text)) {
            $text = preg_replace_callback($pattern, function () use ($line) {
                return $line;
            }, $text, 1);
        } else {
            $text = rtrim($text)."\n".$line."\n";
        }
    }

    return $text;
}

function envRead($file)
{
    $out = array();
    if (! is_file($file)) {
        return $out;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^([A-Z0-9_]+)=(.*)$/', trim($line), $m)) {
            $v = trim($m[2]);
            if (strlen($v) >= 2 && $v[0] === '"' && substr($v, -1) === '"') {
                $v = stripcslashes(substr($v, 1, -1));
            }
            $out[$m[1]] = $v;
        }
    }

    return $out;
}

/** Boots Laravel (console kernel, no web middleware) and runs one Artisan command. */
function artisan($base, $command, array $args = array(), array $env = array())
{
    static $kernel = null;
    foreach ($env as $k => $v) {
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
        putenv($k.'='.$v);
    }
    if ($kernel === null) {
        require_once $base.'/vendor/autoload.php';
        $app = require $base.'/bootstrap/app.php';
        $kernel = $app->make('Illuminate\Contracts\Console\Kernel');
        $kernel->bootstrap();
    }
    try {
        $code = $kernel->call($command, $args);
        $out = $kernel->output();
    } catch (\Throwable $e) {
        $code = 1;
        $out = get_class($e).': '.$e->getMessage()."\n".$e->getFile().':'.$e->getLine();
    }

    return array($code, trim(preg_replace('/\e\[[\d;]*m/', '', $out)));
}

function setupState($base, $webRoot, $importDir)
{
    $env = envRead($base.'/.env');
    $configured = ! empty($env['APP_KEY']) && ($env['DB_CONNECTION'] ?? '') === 'mysql';
    $installed = $configured && is_file($base.'/storage/app/setup-installed');
    $imported = is_file($base.'/storage/app/setup-imported');
    $live = is_link($webRoot) && realpath($webRoot) === realpath($base.'/public');

    return compact('env', 'configured', 'installed', 'imported', 'live');
}

// ---------------------------------------------------------------- guard

if (is_file($lockFile)) {
    page('Setup finished', '<section><h1>Setup is finished</h1><p>This setup tool switched itself off when the site went live.</p><p class="muted">To use it again (for an update), delete <code>acpm-lms/storage/app/setup.lock</code> in cPanel File Manager.</p></section>');
}
if (! is_file($keyFile) || strlen(trim(file_get_contents($keyFile))) < 24) {
    page('Setup disabled', '<section><h1>Setup is disabled</h1><p>The setup key file <code>acpm-lms/deploy/setup.key</code> is missing.</p></section>');
}
$realKey = trim(file_get_contents($keyFile));
$key = isset($_POST['key']) ? (string) $_POST['key'] : '';
$tooBig = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $tooBig = '<div class="error">That file is larger than this server accepts ('.h(ini_get('post_max_size')).'). Upload the XML with File Manager into <code>acpm-lms/storage/app/private/imports</code>, then click <b>Import courses</b> without choosing a file.</div>';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ! hash_equals($realKey, $key)) {
    if ($key !== '') {
        usleep(800000); // slows down guessing
    }
    $msg = $key !== '' ? '<div class="error">That setup key is not right.</div>' : $tooBig;
    page('Enter the setup key', '<section><h1>Set up ACPM Training Hub</h1><p>Enter the setup key you were given with the installation package.</p>'.$msg.'<form method="post"><label for="key">Setup key</label><input type="password" id="key" name="key" autocomplete="off" required autofocus><button>Continue</button></form></section>');
}

$action = isset($_POST['action']) ? (string) $_POST['action'] : 'status';
$flash = '';

// ---------------------------------------------------------------- requirements (no Laravel needed)

$checks = array();
$checks[] = array('PHP 8.2 or newer (8.3 recommended)', version_compare(PHP_VERSION, '8.2.0', '>='), 'This website runs PHP '.PHP_VERSION.'. In WHM → MultiPHP Manager, set acpmtraininghub.com to PHP 8.3, then reload this page.');
foreach (array('bcmath', 'ctype', 'curl', 'dom', 'exif', 'fileinfo', 'gd', 'iconv', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'sodium', 'tokenizer', 'xml', 'zip') as $ext) {
    $checks[] = array('PHP extension: '.$ext, extension_loaded($ext), 'Enable it for this PHP version in WHM → EasyApache 4 → Customize → PHP Extensions (or ask Afrihost).');
}
$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
$canLink = false;
if (function_exists('symlink') && ! in_array('symlink', $disabled, true) && is_writable($base.'/storage/framework')) {
    // Really try it: the go-live switch and uploaded images both depend on links
    $probe = $base.'/storage/framework/setup-link-test';
    @unlink($probe);
    $canLink = @symlink($base.'/public', $probe) && is_link($probe);
    @unlink($probe);
}
$checks[] = array('PHP can create links (symlink)', $canLink, 'The server does not let PHP create links, which the switch to the new site and uploaded images need. Ask Afrihost to allow symlink() for PHP on this account.');
$checks[] = array('PHP can send email (proc_open)', function_exists('proc_open') && ! in_array('proc_open', $disabled, true), 'proc_open() is disabled, so the site cannot hand emails to the server. Ask Afrihost to allow it.');
$owner = function_exists('posix_geteuid') ? (posix_geteuid() === fileowner($base)) : true;
$checks[] = array('PHP runs as the account owner', $owner, 'PHP runs as a different user, so the site cannot save files. In WHM → MultiPHP Manager → PHP-FPM, turn PHP-FPM on for acpmtraininghub.com (or ask Afrihost).');
foreach (array('storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache') as $dir) {
    $checks[] = array('Writable: acpm-lms/'.$dir, is_dir($base.'/'.$dir) && is_writable($base.'/'.$dir), 'The folder is missing or not writable. Re-extract the package in File Manager.');
}
$checks[] = array('Writable: acpm-lms (to save settings)', is_writable($base), 'The acpm-lms folder is not writable. In File Manager, set its permissions to 755.');
$checks[] = array('Installation files present', is_file($base.'/vendor/autoload.php'), 'acpm-lms/vendor is missing. Re-extract the package in File Manager.');
$allOk = true;
foreach ($checks as $c) {
    if (! $c[1]) {
        $allOk = false;
    }
}

// ---------------------------------------------------------------- actions

if ($allOk && $action === 'configure') {
    $db = array(
        'name' => trim((string) ($_POST['db_name'] ?? '')),
        'user' => trim((string) ($_POST['db_user'] ?? '')),
        'pass' => (string) ($_POST['db_pass'] ?? ''),
        'host' => trim((string) ($_POST['db_host'] ?? 'localhost')) ?: 'localhost',
    );
    try {
        new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4', $db['user'], $db['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10));
        $envFile = $base.'/.env';
        $text = is_file($envFile) ? file_get_contents($envFile) : file_get_contents($base.'/.env.example');
        $existing = envRead($envFile);
        $appKey = ! empty($existing['APP_KEY']) ? $existing['APP_KEY'] : 'base64:'.base64_encode(random_bytes(32));
        $text = envSet($text, array(
            'APP_NAME' => 'ACPM Training Hub',
            'APP_ENV' => 'production',
            'APP_KEY' => $appKey,
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://acpmtraininghub.com',
            'APP_TIMEZONE' => 'Africa/Johannesburg',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $db['host'],
            'DB_PORT' => '3306',
            'DB_DATABASE' => $db['name'],
            'DB_USERNAME' => $db['user'],
            'DB_PASSWORD' => $db['pass'],
            'SESSION_SECURE_COOKIE' => 'true',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'sendmail',
            'MAIL_FROM_ADDRESS' => 'noreply@acpmtraininghub.com',
            'MAIL_FROM_NAME' => 'ACPM Training Hub',
        ));
        if (file_put_contents($envFile, $text) === false) {
            throw new RuntimeException('Could not save acpm-lms/.env');
        }
        @chmod($envFile, 0600);
        $flash = '<div class="success">Database connection works and the settings are saved.</div>';
    } catch (\Throwable $e) {
        $flash = '<div class="error"><b>Could not connect to the database.</b><br>'.h($e->getMessage()).'<br><span class="muted">Check the database name, user and password in cPanel → MySQL® Databases, and that the user is added to the database with ALL PRIVILEGES.</span></div>';
    }
}

if ($allOk && $action === 'install') {
    $email = trim((string) ($_POST['admin_email'] ?? ''));
    $pass = (string) ($_POST['admin_password'] ?? '');
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 12) {
        $flash = '<div class="error">Enter a valid email address and a password of at least 12 characters.</div>';
    } else {
        $log = '';
        $ok = true;
        $steps = array(
            // First install starts from an empty database, so a half-finished earlier attempt is cleared.
            file_exists($base.'/storage/app/setup-installed')
                ? array('migrate', array('--force' => true), array())
                : array('migrate:fresh', array('--force' => true), array()),
            array('db:seed', array('--force' => true), array('ADMIN_EMAIL' => $email, 'ADMIN_PASSWORD' => $pass)),
        );
        foreach ($steps as $s) {
            list($code, $out) = artisan($base, $s[0], $s[1], $s[2]);
            $log .= '$ php artisan '.$s[0]."\n".($out !== '' ? $out."\n" : '')."\n";
            if ($code !== 0) {
                $ok = false;
                break;
            }
        }
        if ($ok && ! file_exists($base.'/public/storage')) {
            list($code, $out) = artisan($base, 'storage:link');
            $log .= "\$ php artisan storage:link\n".$out."\n";
            $ok = $code === 0;
        }
        if ($ok) {
            touch($base.'/storage/app/setup-installed');
            $flash = '<div class="success">The site is installed. Your admin account is <b>'.h($email).'</b> (the password was used once and is not stored anywhere in the files).</div><pre>'.h($log).'</pre>';
        } else {
            $flash = '<div class="error"><b>Installation stopped with an error.</b> Copy the text below and send it to your developer.</div><pre>'.h($log).'</pre>';
        }
    }
}

if ($allOk && $action === 'import') {
    if (! is_dir($importDir)) {
        @mkdir($importDir, 0755, true);
    }
    $xml = null;
    if (! empty($_FILES['xml']['tmp_name']) && is_uploaded_file($_FILES['xml']['tmp_name'])) {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($_FILES['xml']['name']));
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xml') {
            $flash = '<div class="error">Choose the WordPress export file (it ends in .xml).</div>';
        } else {
            $xml = $importDir.'/'.$name;
            move_uploaded_file($_FILES['xml']['tmp_name'], $xml);
        }
    } elseif (! empty($_FILES['xml']['error']) && $_FILES['xml']['error'] !== UPLOAD_ERR_NO_FILE) {
        $flash = '<div class="error">The upload failed (error '.(int) $_FILES['xml']['error'].'). The file may be larger than PHP allows: raise upload_max_filesize and post_max_size in WHM → MultiPHP INI Editor.</div>';
    } else {
        $found = glob($importDir.'/*.xml');
        $xml = $found ? $found[0] : null;
        if (! $xml) {
            $flash = '<div class="error">Choose the WordPress export file to upload.</div>';
        }
    }
    if ($xml && $flash === '') {
        $args = array('file' => $xml);
        if (! empty($_POST['source_url'])) {
            $args['--source-url'] = trim((string) $_POST['source_url']);
        }
        list($code, $out) = artisan($base, 'acpm:import-wordpress', $args);
        if ($code === 0) {
            touch($base.'/storage/app/setup-imported');
            $flash = '<div class="success">Courses imported. Read the summary below. You can run the import again at any time: it updates instead of duplicating.</div><pre>'.h($out).'</pre>';
        } else {
            $flash = '<div class="error"><b>The import stopped.</b> Click <b>Import courses</b> again: it continues where it left off. If it stops at the same place, send the text below to your developer.</div><pre>'.h($out).'</pre>';
        }
    }
}

if ($allOk && $action === 'golive') {
    $state = setupState($base, $webRoot, $importDir);
    $backup = $home.'/public_html_wordpress';
    if (empty($_POST['confirm_old'])) {
        $flash = '<div class="error">Tick the box to confirm you checked where the old site lives.</div>';
    } elseif (! $state['installed']) {
        $flash = '<div class="error">Install the site first (step 3).</div>';
    } elseif (file_exists($backup)) {
        $flash = '<div class="error">A folder named <code>public_html_wordpress</code> already exists in the home folder. Rename or remove it in File Manager first.</div>';
    } else {
        $log = '';
        foreach (array('optimize', 'filament:optimize') as $cmd) {
            list($code, $out) = artisan($base, $cmd);
            $log .= '$ php artisan '.$cmd."\n".$out."\n\n";
        }
        if (! @rename($webRoot, $backup)) {
            $flash = '<div class="error">Could not rename <code>public_html</code>. Nothing was changed. Send this message to your developer.</div><pre>'.h($log).'</pre>';
        } elseif (! @symlink($base.'/public', $webRoot)) {
            @rename($backup, $webRoot); // put the old site back
            $flash = '<div class="error">Could not create the link to the new site, so the old site was put back. Nothing else changed. Send this message to your developer.</div>';
        } else {
            $xmls = glob($importDir.'/*.xml');
            foreach ($xmls ? $xmls : array() as $f) {
                @unlink($f);
            }
            @file_put_contents($lockFile, date('c'));
            page('The new site is live', '<section><h1>The new site is live</h1><div class="success">acpmtraininghub.com now serves the new ACPM Training Hub. The old WordPress files are kept, untouched, in the folder <code>public_html_wordpress</code>.</div>
            <p><a href="https://acpmtraininghub.com/" target="_blank" rel="noopener">Open the new site</a> · <a href="https://acpmtraininghub.com/admin" target="_blank" rel="noopener">Open the admin</a></p>
            <p>This setup tool has switched itself off and the uploaded export file was deleted.</p>
            <h2>To undo</h2><p>In cPanel → File Manager, in the home folder: delete <code>public_html</code> (it is only a link) and rename <code>public_html_wordpress</code> back to <code>public_html</code>.</p>
            <h2>Next</h2><p>Continue with "After going live" in DEPLOY.md (cron job and checks).</p><pre>'.h($log).'</pre></section>');
        }
    }
}

if ($allOk && $action === 'update') {
    $log = '';
    $ok = true;
    foreach (array(array('migrate', array('--force' => true)), array('optimize', array()), array('filament:optimize', array())) as $s) {
        list($code, $out) = artisan($base, $s[0], $s[1]);
        $log .= '$ php artisan '.$s[0]."\n".$out."\n\n";
        if ($code !== 0) {
            $ok = false;
            break;
        }
    }
    if ($ok) {
        @file_put_contents($lockFile, date('c'));
        page('Update finished', '<section><h1>Update finished</h1><div class="success">The database is up to date and the site caches are rebuilt. The setup tool has switched itself off again.</div><p>In File Manager you can now delete the folder <code>acpm-lms/public/acpm-setup</code>.</p><pre>'.h($log).'</pre></section>');
    }
    $flash = '<div class="error"><b>The update stopped with an error.</b> Send the text below to your developer.</div><pre>'.h($log).'</pre>';
}

// ---------------------------------------------------------------- page

$state = setupState($base, $webRoot, $importDir);

if ($state['live']) {
    page('Update', '<section><h1>Update ACPM Training Hub</h1><p>The site is already live. After uploading and extracting a new package, run the update: it applies database changes and rebuilds the caches, then switches this tool off again.</p>'.$flash
        .'<form method="post">'.keyField($key).'<input type="hidden" name="action" value="update"><button>Run the update</button></form></section>');
}
$env = $state['env'];
$k = keyField($key);

$stepsList = '<ol class="steps">'
    .'<li class="'.($allOk ? 'done' : 'cur').'">Check the server'.($allOk ? ' ✓' : '').'</li>'
    .'<li class="'.($state['configured'] ? 'done' : ($allOk ? 'cur' : '')).'">Connect the database'.($state['configured'] ? ' ✓' : '').'</li>'
    .'<li class="'.($state['installed'] ? 'done' : ($state['configured'] ? 'cur' : '')).'">Install the site'.($state['installed'] ? ' ✓' : '').'</li>'
    .'<li class="'.($state['imported'] ? 'done' : ($state['installed'] ? 'cur' : '')).'">Import the courses'.($state['imported'] ? ' ✓' : '').'</li>'
    .'<li class="'.($state['installed'] && $state['imported'] ? 'cur' : '').'">Go live</li></ol>';

$rows = '';
foreach ($checks as $c) {
    $rows .= '<tr><td>'.h($c[0]).($c[1] ? '' : '<div class="muted">'.h($c[2]).'</div>').'</td><td>'.($c[1] ? '<span class="ok">OK</span>' : '<span class="bad">Fix</span>').'</td></tr>';
}
$body = '<section><h1>Set up ACPM Training Hub</h1><p class="muted">Work through the steps in order. Each step can be repeated safely.</p>'.$stepsList.'</section>'.$flash;
$body .= '<section><h2>1. Check the server</h2>'.($allOk ? '<div class="success">Everything the site needs is in place.</div>' : '<div class="error">Fix the items marked <b>Fix</b>, then reload.</div>').'<table>'.$rows.'</table>'
    .'<form method="post">'.$k.'<button class="secondary" name="action" value="status">Check again</button></form></section>';

if ($allOk) {
    $body .= '<section><h2>2. Connect the database</h2>'
        .($state['configured'] ? '<div class="success">Connected to <b>'.h($env['DB_DATABASE'] ?? '').'</b>. Submit again only to change the details.</div>' : '<p>Create the database first in cPanel → <b>MySQL® Database Wizard</b>, then enter its details here.</p>')
        .'<form method="post">'.$k.'<input type="hidden" name="action" value="configure">'
        .'<label for="db_name">Database name</label><input type="text" id="db_name" name="db_name" value="'.h($env['DB_DATABASE'] ?? 'acptrnhb_acpmlms').'" required>'
        .'<label for="db_user">Database user</label><input type="text" id="db_user" name="db_user" value="'.h($env['DB_USERNAME'] ?? 'acptrnhb_acpmlms').'" required>'
        .'<label for="db_pass">Database password</label><input type="password" id="db_pass" name="db_pass" autocomplete="new-password" required>'
        .'<input type="hidden" name="db_host" value="localhost"><button>Save and test the connection</button></form></section>';
}
if ($allOk && $state['configured']) {
    $body .= '<section><h2>3. Install the site</h2>'
        .($state['installed'] ? '<div class="success">Installed. Running it again is safe and never resets your admin password.</div>' : '<p>Creates the database tables, the site pages, menus and programme categories, and your admin account.</p>')
        .'<form method="post">'.$k.'<input type="hidden" name="action" value="install">'
        .'<label for="admin_email">Your admin email</label><input type="email" id="admin_email" name="admin_email" required>'
        .'<label for="admin_password">Admin password (at least 12 characters)</label><input type="password" id="admin_password" name="admin_password" minlength="12" autocomplete="new-password" required>'
        .'<p class="muted">You will log in to https://acpmtraininghub.com/admin with these. The password is not saved in any file.</p>'
        .'<button>Install</button></form></section>';
}
if ($allOk && $state['installed']) {
    $uploaded = glob($importDir.'/*.xml');
    $body .= '<section><h2>4. Import the courses</h2>'
        .'<p>Upload the WordPress export file (<code>acpmtraininghub.WordPress.2026-12-13.xml</code>) from your computer. The import copies the courses, lessons, quizzes and certificates, and downloads about 250 MB of course files from the old site. It takes a few minutes: keep this page open.</p>'
        .($uploaded ? '<div class="note">Already uploaded: <b>'.h(basename($uploaded[0])).'</b>. Leave the file field empty to use it again.</div>' : '')
        .'<form method="post" enctype="multipart/form-data">'.$k.'<input type="hidden" name="action" value="import">'
        .'<label for="xml">WordPress export file (.xml)</label><input type="file" id="xml" name="xml" accept=".xml">'
        .'<label for="source_url">Where the old site\'s files are (leave empty while the old site is still on the main domain)</label><input type="text" id="source_url" name="source_url" placeholder="https://old.acpmtraininghub.com">'
        .'<button>Import courses</button></form></section>';

    $body .= '<section><h2>5. Go live</h2>'
        .'<p>Switches acpmtraininghub.com from the old WordPress site to the new site, in under a second. The WordPress files are kept, untouched, in a folder named <code>public_html_wordpress</code>, so the switch can be undone in File Manager.</p>'
        .(! $state['imported'] ? '<div class="note">You have not imported the courses yet (step 4). Import them first: the course files download from the old site, which is still on the main domain until you go live.</div>' : '')
        .'<div class="note"><b>Check first:</b> in cPanel → <b>Domains</b>, the document root of <code>old.acpmtraininghub.com</code> must <b>not</b> be inside <code>public_html</code> (for example <code>/old.acpmtraininghub.com</code> is fine; <code>/public_html/old</code> is not).</div>'
        .'<form method="post">'.$k.'<input type="hidden" name="action" value="golive">'
        .'<label style="font-weight:400"><input type="checkbox" name="confirm_old" value="1"> I checked: the old. site is not inside public_html.</label>'
        .'<button class="danger">Go live now</button></form></section>';
}

page('Setup', $body);
