<?php

use Drupal\commerce_order\Entity\OrderType;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductAttribute;
use Drupal\commerce_product\Entity\ProductAttributeValue;
use Drupal\commerce_product\Entity\ProductType;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_product\Entity\ProductVariationType;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\system\Entity\Menu;
use Drupal\user\Entity\Role;

/**
 * Carga reanudable del catalogo academico. No elimina productos ni pedidos.
 */
$manager = \Drupal::entityTypeManager();
$state = \Drupal::state();
$source = json_decode(file_get_contents(__DIR__ . '/catalogo-demo.json'), TRUE, 512, JSON_THROW_ON_ERROR);
$data = $source['products'] ?? [];
if (count($data) !== 12 || ($source['currency'] ?? '') !== 'PEN') {
  throw new \RuntimeException('Se esperaba un catalogo de 12 productos en PEN.');
}
foreach (['jomatex_catalogo', 'jomatex_portal', 'commerce_checkout', 'image', 'options'] as $module) {
  if (!\Drupal::moduleHandler()->moduleExists($module)) {
    throw new \RuntimeException('Primero habilita el modulo ' . $module);
  }
}
$product_type = ProductType::load('default');
$variation_type = ProductVariationType::load('default');
if ($product_type === NULL || $variation_type === NULL) {
  throw new \RuntimeException('Falta el tipo default de producto o variante. No se realizaron cambios.');
}
$variation_storage = $manager->getStorage('commerce_product_variation');
$originals = $variation_storage->loadByProperties(['sku' => 'DEMO-CHAL-001']);
$original = $originals ? reset($originals) : NULL;
if ($original === NULL || $original->bundle() !== 'default' || $original->getProduct() === NULL) {
  throw new \RuntimeException('No se encontro DEMO-CHAL-001 con su producto default. Comparte tu SKU antes de continuar.');
}
$original_product = $original->getProduct();
if ($original_product->bundle() !== 'default' || !$original_product->isPublished() || !$original->isPublished()) {
  throw new \RuntimeException('El chal original debe ser un producto default y estar publicado junto con su variante.');
}
$stores = $original_product->getStores();
$store = $stores ? reset($stores) : NULL;
if ($store === NULL || $original->getPrice() === NULL || $original->getPrice()->getCurrencyCode() !== 'PEN') {
  throw new \RuntimeException('Revisa la tienda y el precio PEN del chal original.');
}
$permissions = \Drupal::service('user.permissions')->getPermissions();
foreach (['access content', 'view commerce_product', 'access checkout'] as $permission) {
  if (!isset($permissions[$permission])) {
    throw new \RuntimeException('No se registra el permiso ' . $permission);
  }
}
$field_types = ['field_jm_imagen' => 'image', 'field_jm_categoria' => 'list_string'];
foreach ($field_types as $name => $type) {
  $existing = FieldStorageConfig::loadByName('commerce_product', $name);
  if ($existing !== NULL && $existing->getType() !== $type) {
    throw new \RuntimeException('El campo ' . $name . ' ya existe con un tipo distinto.');
  }
}
$definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('commerce_product_variation', 'default');
foreach ($definitions as $name => $definition) {
  if (str_starts_with($name, 'attribute_') && $name !== 'attribute_jm_color') {
    throw new \RuntimeException('El tipo default contiene el atributo adicional ' . $name . '. Se requiere adaptar la carga antes de continuar.');
  }
}
$map = $state->get('jomatex.catalogo.products', []);
$map['chal'] = (int) $original_product->id();
$seen_skus = [];
foreach ($data as $row) {
  if (!preg_match('/^[a-z0-9_]+$/', $row['key']) || !preg_match('/^\d+\.\d{2}$/', $row['price']) || count($row['colors']) !== 2 || count($row['skus']) !== 2) {
    throw new \RuntimeException('Registro de catalogo invalido.');
  }
  if (!is_file(__DIR__ . '/images/' . basename($row['image']))) {
    throw new \RuntimeException('Falta la imagen ' . $row['image']);
  }
  foreach ($row['skus'] as $sku) {
    if (isset($seen_skus[$sku])) {
      throw new \RuntimeException('SKU repetido en el archivo: ' . $sku);
    }
    $seen_skus[$sku] = TRUE;
    $matches = $variation_storage->loadByProperties(['sku' => $sku]);
    foreach ($matches as $match) {
      if ($match->bundle() !== 'default' || empty($map[$row['key']]) || (int) $match->getProductId() !== (int) $map[$row['key']]) {
        throw new \RuntimeException('El SKU ' . $sku . ' ya pertenece a otro producto. Se conserva sin modificar.');
      }
    }
  }
}
echo 'Prevalidacion: 12 fichas y 24 SKU previstos. Tienda: ' . $store->label() . "\n";
echo 'Chal conservado: product/' . $original_product->id() . '; precio actual PEN ' . $original->getPrice()->getNumber() . "\n";
if (getenv('JOMATEX_CATALOGO_DRY_RUN') === '1') {
  echo "Modo de revision: no se modificaron datos ni configuraciones.\n";
  return;
}

// Campos nuevos. Nunca convierte ni elimina campos existentes.
if (FieldStorageConfig::loadByName('commerce_product', 'field_jm_imagen') === NULL) {
  FieldStorageConfig::create(['entity_type' => 'commerce_product', 'field_name' => 'field_jm_imagen', 'type' => 'image', 'cardinality' => 1])->save();
}
if (FieldConfig::loadByName('commerce_product', 'default', 'field_jm_imagen') === NULL) {
  FieldConfig::create([
    'entity_type' => 'commerce_product', 'bundle' => 'default', 'field_name' => 'field_jm_imagen',
    'label' => 'Imagen referencial', 'required' => FALSE,
    'settings' => ['file_directory' => 'jomatex/catalogo', 'file_extensions' => 'png jpg jpeg webp', 'alt_field' => TRUE, 'alt_field_required' => TRUE],
  ])->save();
}
if (FieldStorageConfig::loadByName('commerce_product', 'field_jm_categoria') === NULL) {
  FieldStorageConfig::create([
    'entity_type' => 'commerce_product', 'field_name' => 'field_jm_categoria', 'type' => 'list_string', 'cardinality' => 1,
    'settings' => ['allowed_values' => ['prendas' => 'Prendas', 'accesorios' => 'Accesorios', 'hogar' => 'Hogar']],
  ])->save();
}
if (FieldConfig::loadByName('commerce_product', 'default', 'field_jm_categoria') === NULL) {
  FieldConfig::create(['entity_type' => 'commerce_product', 'bundle' => 'default', 'field_name' => 'field_jm_categoria', 'label' => 'Colección', 'required' => FALSE])->save();
}
$attribute = ProductAttribute::load('jm_color');
if ($attribute === NULL) {
  $attribute = ProductAttribute::create(['id' => 'jm_color', 'label' => 'Color', 'elementType' => 'select']);
  $attribute->save();
}
if (FieldConfig::loadByName('commerce_product_variation', 'default', 'attribute_jm_color') === NULL) {
  \Drupal::service('commerce_product.attribute_field_manager')->createField($attribute, 'default');
}
$attribute_field = FieldConfig::loadByName('commerce_product_variation', 'default', 'attribute_jm_color');
if ($attribute_field === NULL) {
  throw new \RuntimeException('No se pudo crear el campo de color.');
}
// Permite conservar otras variantes anteriores que no tuvieran color.
$attribute_field->setRequired(FALSE);
$attribute_field->save();
$colors = [];
foreach (['Natural', 'Marrón', 'Gris', 'Terracota', 'Azul'] as $name) {
  $found = $manager->getStorage('commerce_product_attribute_value')->loadByProperties(['attribute' => 'jm_color', 'name' => $name]);
  $value = $found ? reset($found) : ProductAttributeValue::create(['attribute' => 'jm_color', 'name' => $name]);
  if ($value->isNew()) {
    $value->save();
  }
  $colors[$name] = (int) $value->id();
}
$product_type->set('multipleVariations', TRUE);
$product_type->set('injectVariationFields', TRUE);
$product_type->save();
$variation_type->setGenerateTitle(TRUE);
$variation_type->save();
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
$manager->getStorage('commerce_product')->resetCache();
$variation_storage->resetCache();

$directory = 'public://jomatex/catalogo';
if (!\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
  throw new \RuntimeException('No se puede escribir en public://jomatex/catalogo.');
}
$created = 0;
$new_variations = 0;
foreach ($data as $row) {
  $product = !empty($map[$row['key']]) ? Product::load($map[$row['key']]) : NULL;
  if ($product === NULL) {
    $product = Product::create([
      'type' => 'default', 'uid' => 1, 'langcode' => 'es', 'title' => $row['title'],
      'stores' => [['target_id' => $store->id()]], 'status' => 1,
    ]);
    if ($product->hasField('body')) {
      $product->set('body', ['value' => '<p>Ficha de demostración del prototipo académico JOMATEX.</p><p>Nombre, precio y colores de prueba. La imagen es una ilustración referencial; no describe un producto real confirmado de la empresa.</p><p>Selecciona un color para agregar la variante al carrito. La compra de prueba no genera un cobro real.</p>', 'format' => 'basic_html']);
    }
    $product->save();
    $map[$row['key']] = (int) $product->id();
    $state->set('jomatex.catalogo.products', $map);
    $created++;
  }
  // Solo completa campos vacios: conserva las ediciones posteriores del usuario.
  if ($product->get('field_jm_categoria')->isEmpty()) {
    $product->set('field_jm_categoria', $row['category']);
  }
  if ($product->get('field_jm_imagen')->isEmpty()) {
    $bytes = file_get_contents(__DIR__ . '/images/' . basename($row['image']));
    $size = getimagesizefromstring($bytes);
    if ($size === FALSE) {
      throw new \RuntimeException('Imagen PNG invalida: ' . $row['image']);
    }
    $file = \Drupal::service('file.repository')->writeData($bytes, $directory . '/' . basename($row['image']), FileExists::Replace);
    $file->setPermanent();
    $file->save();
    $product->set('field_jm_imagen', ['target_id' => $file->id(), 'alt' => 'Ilustración referencial de ' . $product->getTitle(), 'width' => $size[0], 'height' => $size[1]]);
  }
  $product->save();
  foreach ($row['skus'] as $index => $sku) {
    $found = $variation_storage->loadByProperties(['sku' => $sku]);
    $variation = $found ? reset($found) : NULL;
    if ($variation === NULL) {
      $variation = ProductVariation::create([
        'type' => 'default', 'product_id' => $product->id(), 'uid' => 1, 'langcode' => 'es',
        'sku' => $sku, 'title' => $product->getTitle() . ' - ' . $row['colors'][$index],
        'status' => 1, 'price' => new Price($row['price'], 'PEN'),
        'attribute_jm_color' => ['target_id' => $colors[$row['colors'][$index]]],
      ]);
      $violations = $variation->validate();
      if (count($violations) > 0) {
        $messages = [];
        foreach ($violations as $violation) {
          $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
        }
        throw new \RuntimeException('Variante ' . $sku . ': ' . implode('; ', $messages));
      }
      $variation->save();
      $new_variations++;
    }
    elseif ($variation->get('attribute_jm_color')->isEmpty()) {
      $variation->set('attribute_jm_color', ['target_id' => $colors[$row['colors'][$index]]]);
      $variation->save();
    }
    $attached = array_map('intval', array_column($product->get('variations')->getValue(), 'target_id'));
    if (!in_array((int) $variation->id(), $attached, TRUE)) {
      $product->addVariation($variation);
      $product->save();
    }
  }
  echo 'Lista: ' . $product->getTitle() . ' (product/' . $product->id() . ")\n";
}
$state->set('jomatex.catalogo.products', $map);

// Presentacion de fichas y formularios de administracion.
// Commerce no garantiza un entity_view_mode "full". El modo default no
// requiere esa entidad de configuracion y permite la presentacion de respaldo.
foreach (['default'] as $mode) {
  $display = EntityViewDisplay::load('commerce_product.default.' . $mode) ?: EntityViewDisplay::create(['targetEntityType' => 'commerce_product', 'bundle' => 'default', 'mode' => $mode, 'status' => TRUE]);
  $display->setComponent('field_jm_imagen', ['type' => 'image', 'label' => 'hidden', 'weight' => -20, 'settings' => ['image_style' => '', 'image_link' => '']]);
  $display->setComponent('field_jm_categoria', ['type' => 'list_default', 'label' => 'hidden', 'weight' => -10]);
  $display->setComponent('body', ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0]);
  $display->setComponent('variations', ['type' => 'commerce_add_to_cart', 'label' => 'hidden', 'weight' => 10, 'settings' => ['combine' => TRUE]]);
  $display->removeComponent('title');
  $display->save();
}
$form = EntityFormDisplay::load('commerce_product.default.default') ?: EntityFormDisplay::create(['targetEntityType' => 'commerce_product', 'bundle' => 'default', 'mode' => 'default', 'status' => TRUE]);
$form->setComponent('field_jm_imagen', ['type' => 'image_image', 'weight' => 10]);
$form->setComponent('field_jm_categoria', ['type' => 'options_select', 'weight' => 9]);
$form->save();
$variant_form = EntityFormDisplay::load('commerce_product_variation.default.default') ?: EntityFormDisplay::create(['targetEntityType' => 'commerce_product_variation', 'bundle' => 'default', 'mode' => 'default', 'status' => TRUE]);
$variant_form->setComponent('attribute_jm_color', ['type' => 'options_select', 'weight' => 5]);
$variant_form->save();
foreach (['default'] as $mode) {
  $display = EntityViewDisplay::load('commerce_product_variation.default.' . $mode) ?: EntityViewDisplay::create(['targetEntityType' => 'commerce_product_variation', 'bundle' => 'default', 'mode' => $mode, 'status' => TRUE]);
  $display->setComponent('price', ['type' => 'commerce_price_default', 'label' => 'hidden', 'weight' => 5]);
  $display->setComponent('sku', ['type' => 'string', 'label' => 'above', 'weight' => 7]);
  $display->removeComponent('attribute_jm_color');
  $display->save();
}

// Enlaces nuevos sin reemplazar el contenido de Colecciones.
if (Menu::load('jomatex-main') !== NULL) {
  foreach (['catalogo' => ['Catálogo', 'internal:/catalogo', 3], 'carrito' => ['Carrito', 'internal:/cart', 4]] as $key => $definition) {
    $links = $manager->getStorage('menu_link_content')->loadByProperties(['menu_name' => 'jomatex-main', 'link.uri' => $definition[1]]);
    if (!$links) {
      $link = MenuLinkContent::create(['title' => $definition[0], 'menu_name' => 'jomatex-main', 'link' => ['uri' => $definition[1]], 'weight' => $definition[2], 'enabled' => TRUE]);
      $link->save();
    }
  }
}
foreach (['anonymous', 'authenticated'] as $role_id) {
  $role = Role::load($role_id);
  if ($role === NULL) {
    throw new \RuntimeException('No existe el rol ' . $role_id);
  }
  foreach (['access content', 'view commerce_product', 'access checkout'] as $permission) {
    $role->grantPermission($permission);
  }
  $role->save();
}
$order_type = OrderType::load('default');
$flow_id = $order_type ? $order_type->getThirdPartySetting('commerce_checkout', 'checkout_flow', 'default') : 'default';
$checkout = \Drupal::configFactory()->getEditable('commerce_checkout.commerce_checkout_flow.' . $flow_id);
if (!$checkout->isNew() && $checkout->get('configuration.panes.login') !== NULL) {
  $checkout->set('configuration.panes.login.allow_guest_checkout', TRUE);
  $checkout->save();
  echo 'Compra como invitado habilitada en el flujo: ' . $flow_id . "\n";
}
else {
  echo "AVISO: revisa manualmente Permitir compra como invitado en el flujo de checkout.\n";
}
echo 'Productos nuevos: ' . $created . '; variantes nuevas: ' . $new_variations . ".\n";
echo "Catalogo preparado. Abrir http://localhost:8080/catalogo\n";
echo "Los precios y las imagenes son de demostracion. No se verifico una compra real.\n";
