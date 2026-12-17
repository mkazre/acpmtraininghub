<?php

/*
 * Builds a small update: php deploy/make-patch.php ../deploy-package/acpm-patch-N.zip
 * Holds every file changed since the first full package went live, so any patch can be skipped.
 * VERSION goes in last, so nothing runs before every file is there.
 */
const LIVE_SINCE = 'c5ea599';
const SKIP = '#^(tests/|node_modules/|package(-lock)?\.json$|vite\.config\.js$|resources/(js|css)/|deploy/(setup\.key|make-patch\.php)$|\.env|storage/|public/build/|VERSION$)|\.(zip|xml|xlsx|csv|sqlite|sql|key|pem)$#i';

chdir(dirname(__DIR__));
$out = $argv[1] ?? exit("Name the zip file to make.\n");
$git = function (string $command): array {
    exec('git -c core.quotepath=off '.$command, $lines, $code);
    $code === 0 || exit("git failed: $command\n");

    return $lines;
};

$files = array_unique([...$git('diff --relative --name-only --diff-filter=AMR '.LIVE_SINCE), ...$git('ls-files --others --exclude-standard')]);
$files = array_values(array_filter($files, fn ($f) => ! preg_match(SKIP, $f) && is_file($f)));
sort($files);
$files = [...$files, ...glob('public/build/manifest.json'), ...glob('public/build/assets/*'), 'VERSION'];

is_file($out) && unlink($out);
$zip = new ZipArchive;
$zip->open($out, ZipArchive::CREATE) === true || exit("Cannot write $out\n");
foreach ($files as $file) {
    $zip->addFile($file, 'acpm-lms/'.$file);
}
$zip->close() || exit("Could not finish the zip.\n");
echo count($files).' files, '.round(filesize($out) / 1048576, 1)." MB\n";
