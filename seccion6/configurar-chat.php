<?php

use Drupal\user\Entity\Role;

if (!\Drupal::moduleHandler()->moduleExists('jomatex_portal')) {
  throw new \RuntimeException('Primero habilitar el modulo jomatex_portal.');
}
$permission = 'view commerce_product';
$permissions = \Drupal::service('user.permissions')->getPermissions();
if (!isset($permissions[$permission])) {
  throw new \RuntimeException('Commerce no registra view commerce_product. Revisar los modulos antes de continuar.');
}
// Solo lectura publica: no concede permisos para administrar ni consultar pedidos.
foreach (['anonymous', 'authenticated'] as $role_id) {
  $role = Role::load($role_id);
  if ($role === NULL) {
    throw new \RuntimeException('No existe el rol ' . $role_id);
  }
  $role->grantPermission('access content');
  $role->grantPermission($permission);
  $role->save();
}
\Drupal::configFactory()->getEditable('jomatex_portal.settings')
  ->set('enabled', TRUE)
  ->set('webhook_url', 'http://localhost:5678/webhook/jomatex-chat-portal')
  ->save();
echo "Chat configurado. Lectura publica del catalogo habilitada.\n";
echo "Catalogo: http://localhost:8080/jomatex/api/catalogo\n";
echo "Chat: http://localhost:8080/\n";
