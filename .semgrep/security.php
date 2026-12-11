<?php
// ruleid: php-eval
eval($code);
// ok: php-eval
json_decode($code);
// ruleid: php-unserialize-request
unserialize($_POST['payload']);
$payload = $_COOKIE['data'];
// ruleid: php-unserialize-request
maybe_unserialize($payload);
// ok: php-unserialize-request
json_decode($_POST['payload'], true);
// ruleid: wordpress-disabled-tls-verification
wp_remote_get($url, array('sslverify' => false));
// ruleid: wordpress-disabled-tls-verification
wp_remote_post($url, ['sslverify' => false, 'timeout' => 5]);
// ok: wordpress-disabled-tls-verification
wp_remote_get($url, array('sslverify' => true));
// ok: wordpress-disabled-tls-verification
wp_remote_get($url);
