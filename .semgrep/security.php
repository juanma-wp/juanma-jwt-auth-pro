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
$request = null;
// ruleid: php-unserialize-request
unserialize($request->get_param('payload'));
// ruleid: wordpress-disabled-tls-verification
wp_remote_get($url, array('sslverify' => false));
// ruleid: wordpress-disabled-tls-verification
wp_remote_post($url, ['sslverify' => false, 'timeout' => 5]);
// ruleid: wordpress-disabled-tls-verification
wp_remote_head($url, array('sslverify' => false));
// ok: wordpress-disabled-tls-verification
wp_remote_get($url, array('sslverify' => true));
// ok: wordpress-disabled-tls-verification
wp_remote_get($url);
// ruleid: wordpress-missing-permission-callback
register_rest_route('example/v1', '/open', array('methods' => 'GET', 'callback' => 'example_cb'));
// ok: wordpress-missing-permission-callback
register_rest_route('example/v1', '/closed', array('methods' => 'GET', 'callback' => 'example_cb', 'permission_callback' => 'example_can'));
// ok: wordpress-missing-permission-callback
register_rest_route('example/v1', '/nested', array(array('methods' => 'GET', 'callback' => 'example_cb', 'permission_callback' => 'example_can')));
// ruleid: wordpress-return-true-permission-callback
register_rest_route('example/v1', '/public', array('methods' => 'GET', 'callback' => 'example_cb', 'permission_callback' => '__return_true'));
// ok: wordpress-return-true-permission-callback
register_rest_route('example/v1', '/public-named', array('methods' => 'GET', 'callback' => 'example_cb', 'permission_callback' => 'example_public'));
