<?php
// ACPM Training Hub setup bridge (public_html/acpm-setup/). Loads the setup tool from the acpm-lms
// folder. The tool needs the private setup key and switches itself off once the site is live.
$up = dirname(__DIR__, 2);
// Before go-live this file sits in /home/<user>/public_html/acpm-setup; afterwards public_html links to
// acpm-lms/public, so the same file resolves to /home/<user>/acpm-lms/public/acpm-setup.
define('ACPM_BASE', is_file($up.'/artisan') ? $up : $up.'/acpm-lms');
require ACPM_BASE.'/deploy/setup.php';
