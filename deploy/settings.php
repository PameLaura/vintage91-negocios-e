<?php

$databases['default']['default'] = [
  'database' => 'vintage91',
  'username' => 'vintage91',
  'password' => getenv('DB_PASSWORD'),
  'prefix' => '',
  'host' => 'db',
  'port' => '3306',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'driver' => 'mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];
$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT');
$settings['file_private_path'] = '/var/drupal-private';
$settings['update_free_access'] = FALSE;
$settings['trusted_host_patterns'] = ['^localhost$', '^127\\.0\\.0\\.1$'];
if ($host = getenv('SITE_HOST')) {
  $settings['trusted_host_patterns'][] = '^' . preg_quote($host, '/') . '$';
}
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = ['172.30.91.2'];
$settings['reverse_proxy_trusted_headers'] =
  \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR |
  \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO;
$settings['vintage91_n8n_chat_url'] = 'http://n8n:5678/webhook/vintage91-chat';

$settings['vintage91_apiperu_token'] = getenv('APIPERU_TOKEN') ?: '';
$settings['trusted_host_patterns'][] = '^54\.163\.57\.188$';
