<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/sanitize.php';
require_once dirname(__FILE__) . '/classes/fields.php';
require_once dirname(__FILE__) . '/classes/meta.php';

\hdquiz\_hd_fields::init(__FILE__);