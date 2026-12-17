<?php

/** Run inside a bootstrapped Drupal through drush php:script. */

use Drupal\block\Entity\Block;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\system\Entity\Menu;

$modules = ['node', 'text', 'field_ui', 'menu_link_content', 'path', 'path_alias', 'block'];
\Drupal::service('module_installer')->install($modules);
if (!NodeType::load('page')) {
  NodeType::create(['type' => 'page', 'name' => 'Página básica', 'description' => 'Páginas informativas de JOMATEX.'])->save();
}

$definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', 'page');
$body_field = NULL;
$source_field = NULL;
foreach (['field_contenido', 'field_cuerpo', 'body'] as $candidate) {
  if (isset($definitions[$candidate]) && in_array($definitions[$candidate]->getType(), ['text_long', 'text_with_summary'], TRUE)) {
    $body_field = $candidate;
    break;
  }
}
if ($body_field === NULL) {
  // A short text field cannot hold the long HTML used by the portal pages.
  // Create separate storage instead of changing or deleting populated storage.
  foreach (['field_cuerpo', 'body'] as $candidate) {
    if (isset($definitions[$candidate])) {
      if ($definitions[$candidate]->getType() !== 'text') {
        throw new RuntimeException("El campo $candidate requiere revisar su tipo antes de copiar sus datos.");
      }
      $source_field = $candidate;
      break;
    }
  }
  $body_field = 'field_contenido';
  $storage = FieldStorageConfig::loadByName('node', $body_field);
  if ($storage && $storage->getType() !== 'text_long') {
    throw new RuntimeException('Ya existe field_contenido con otro tipo. Se conserva; revisar antes de continuar.');
  }
  if (!$storage) {
    $cardinality = $source_field ? $definitions[$source_field]->getFieldStorageDefinition()->getCardinality() : 1;
    FieldStorageConfig::create(['field_name' => $body_field, 'entity_type' => 'node', 'type' => 'text_long', 'cardinality' => $cardinality])->save();
  }
  if (!FieldConfig::loadByName('node', 'page', $body_field)) {
    FieldConfig::create(['field_name' => $body_field, 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Cuerpo', 'translatable' => $source_field ? $definitions[$source_field]->isTranslatable() : FALSE])->save();
  }
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  $definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', 'page');
}
// Resume safely if a previous run already created the new field.
if ($body_field === 'field_contenido' && $source_field === NULL) {
  foreach (['field_cuerpo', 'body'] as $candidate) {
    if (isset($definitions[$candidate]) && $definitions[$candidate]->getType() === 'text') {
      $source_field = $candidate;
      break;
    }
  }
}
$field_type = $definitions[$body_field]->getType();
if ($source_field !== NULL) {
  $migration_state = \Drupal::state()->get('jomatex.portal.body_migrated', []);
  $node_storage = \Drupal::entityTypeManager()->getStorage('node');
  $existing_ids = $node_storage->getQuery()->accessCheck(FALSE)->condition('type', 'page')->execute();
  $copied = 0;
  foreach ($node_storage->loadMultiple($existing_ids) as $existing_node) {
    if (!empty($migration_state[$existing_node->id()])) {
      continue;
    }
    $changed = FALSE;
    foreach ($existing_node->getTranslationLanguages() as $langcode => $language) {
      $translation = $existing_node->getTranslation($langcode);
      if ($translation->get($body_field)->isEmpty() && !$translation->get($source_field)->isEmpty()) {
        $translation->set($body_field, $translation->get($source_field)->getValue());
        $changed = TRUE;
      }
    }
    if ($changed) {
      $existing_node->setNewRevision(TRUE);
      $existing_node->setRevisionLogMessage('Copia del cuerpo a un campo de texto largo; campo original conservado.');
      $existing_node->save();
      $copied++;
    }
    $migration_state[$existing_node->id()] = TRUE;
    \Drupal::state()->set('jomatex.portal.body_migrated', $migration_state);
  }
  echo "Contenido copiado a $body_field en $copied página(s); $source_field se conserva.\n";
  // Hide the old field without deleting its data. It must not be required for
  // new pages, since users will now enter their content in the long text field.
  $source_config = FieldConfig::loadByName('node', 'page', $source_field);
  if ($source_config) {
    $source_config->setRequired(FALSE)->save();
  }
}
$form = \Drupal::service('entity_display.repository')->getFormDisplay('node', 'page');
$form->setComponent($body_field, ['type' => $field_type === 'text_with_summary' ? 'text_textarea_with_summary' : 'text_textarea', 'weight' => 5]);
$display = \Drupal::service('entity_display.repository')->getViewDisplay('node', 'page');
$display->setComponent($body_field, ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0]);
if ($source_field !== NULL) {
  $form->removeComponent($source_field);
  $display->removeComponent($source_field);
}
$form->save();
$display->save();
$type = NodeType::load('page');
$type->setDisplaySubmitted(FALSE);
$type->save();

$format = \Drupal::entityTypeManager()->getStorage('filter_format')->load('basic_html');
if (!$format) {
  throw new RuntimeException('No existe el formato basic_html. Revisar los formatos de texto antes de crear las páginas.');
}
$pages = [
  'inicio' => [
    'title' => 'Inicio',
    'body' => '<h2>El arte de tejer nuestra identidad</h2><p>En JOMATEX, el trabajo textil se vincula con el origen y las técnicas artesanales de la región Puno. Explora nuestra empresa y las líneas que dan forma a este prototipo comercial.</p>',
  ],
  'empresa' => [
    'title' => 'Nuestra empresa',
    'body' => '<h2>Una historia que comenzó en Juliaca</h2><p>JOMATEX SRL es una empresa artesanal familiar constituida en Juliaca, región Puno, en 2010. Su actividad comprende la producción y comercialización de textiles elaborados con fibras de alpaca y algodón.</p><h2>Trabajo artesanal con identidad regional</h2><p>La empresa describe una red de colaboración con artesanos y artesanas del altiplano, así como una trayectoria de participación en ferias y comercialización nacional e internacional.</p><h2>La propuesta de este portal</h2><p>Este prototipo académico propone reunir la presentación de la empresa, el catálogo, el registro de pedidos de prueba y la atención automatizada mediante n8n.</p><p>Fuente institucional: <a href="https://www.jomatex.com/sobre-jomatex/">Sobre JOMATEX</a>.</p>',
  ],
  'colecciones' => [
    'title' => 'Nuestras colecciones',
    'body' => '<p>Conoce las líneas que organizarán el catálogo del prototipo. Los productos y sus variantes se incorporarán en la siguiente sección de desarrollo.</p><h2 id="prendas">Prendas</h2><p>Una selección de prendas textiles para explorar materiales, diseños y variantes.</p><h2 id="accesorios">Accesorios</h2><p>Detalles textiles que complementan el uso cotidiano.</p><h2 id="hogar">Hogar</h2><p>Texturas y piezas decorativas para distintos espacios.</p><p>Las categorías corresponden a la organización propuesta del portal. Las fichas comerciales se completarán con productos identificados y datos de demostración cuando corresponda.</p>',
  ],
  'contacto' => [
    'title' => 'Contacto',
    'body' => '<p>Estos son los canales publicados por JOMATEX en su sitio institucional. El prototipo no envía solicitudes automáticamente a la empresa.</p><h2>Correo de contacto</h2><p><a href="mailto:gerencia@jomatex.com">gerencia@jomatex.com</a></p><h2>Centro de producción</h2><p>Urbanización Chanu Chanu I Etapa, manzana K, lote 06. Puno, Perú.</p><h2>Sitio institucional</h2><p><a href="https://www.jomatex.com/contactanos/">Consultar los canales oficiales de JOMATEX</a>.</p><h2>Atención en el prototipo</h2><p>El chat y el registro de solicitudes se incorporarán durante la integración con n8n.</p>',
  ],
];
$state = \Drupal::state();
$ids = $state->get('jomatex.portal.nodes', []);
foreach ($pages as $slug => $data) {
  $alias = '/' . $slug;
  if (!empty($ids[$slug]) && Node::load($ids[$slug])) {
    echo "Se conserva la página existente: $alias\n";
    continue;
  }
  $aliases = \Drupal::entityTypeManager()->getStorage('path_alias')->loadByProperties(['alias' => $alias]);
  if ($aliases) {
    throw new RuntimeException("Ya existe el alias $alias sin registro de este instalador. Se conserva; revisar antes de continuar.");
  }
  $node = Node::create([
    'type' => 'page',
    'title' => $data['title'],
    'langcode' => 'es',
    'status' => 1,
    'uid' => 1,
    $body_field => ['value' => $data['body'], 'format' => 'basic_html'],
  ]);
  $node->save();
  PathAlias::create(['path' => '/node/' . $node->id(), 'alias' => $alias, 'langcode' => 'es'])->save();
  $ids[$slug] = (int) $node->id();
  $state->set('jomatex.portal.nodes', $ids);
  echo "Creada: $alias (node/" . $node->id() . ")\n";
}

if (!Menu::load('jomatex-main')) {
  Menu::create(['id' => 'jomatex-main', 'label' => 'JOMATEX Navegación', 'description' => 'Navegación del prototipo JOMATEX.'])->save();
}
$links = $state->get('jomatex.portal.links', []);
$weight = 0;
foreach (['inicio' => 'Inicio', 'empresa' => 'Empresa', 'colecciones' => 'Colecciones', 'contacto' => 'Contacto'] as $slug => $label) {
  if (!empty($links[$slug]) && MenuLinkContent::load($links[$slug])) {
    $weight++;
    continue;
  }
  $link = MenuLinkContent::create(['title' => $label, 'menu_name' => 'jomatex-main', 'link' => ['uri' => 'entity:node/' . $ids[$slug]], 'weight' => $weight++, 'enabled' => TRUE]);
  $link->save();
  $links[$slug] = (int) $link->id();
  $state->set('jomatex.portal.links', $links);
}

\Drupal::service('theme_installer')->install(['jomatex', 'claro']);
$factory = \Drupal::configFactory();
if (!$state->get('jomatex.portal.configured', FALSE)) {
  // Only disable blocks copied into this new theme during its first install.
  foreach (\Drupal::entityTypeManager()->getStorage('block')->loadByProperties(['theme' => 'jomatex']) as $block) {
    $block->disable()->save();
  }
  $blocks = [
    ['id' => 'jomatex_main', 'plugin' => 'system_main_block', 'region' => 'content', 'weight' => 0, 'settings' => []],
    ['id' => 'jomatex_title', 'plugin' => 'page_title_block', 'region' => 'content', 'weight' => -20, 'settings' => [], 'visibility' => ['request_path' => ['id' => 'request_path', 'negate' => TRUE, 'pages' => '<front>']]],
    ['id' => 'jomatex_tasks', 'plugin' => 'local_tasks_block', 'region' => 'content', 'weight' => -10, 'settings' => ['primary' => TRUE, 'secondary' => TRUE]],
    ['id' => 'jomatex_notices', 'plugin' => 'system_messages_block', 'region' => 'highlighted', 'weight' => 0, 'settings' => []],
    ['id' => 'jomatex_navigation', 'plugin' => 'system_menu_block:jomatex-main', 'region' => 'primary_menu', 'weight' => 0, 'settings' => ['level' => 1, 'depth' => 1, 'expand_all_items' => FALSE]],
  ];
  foreach ($blocks as $definition) {
    $settings = array_merge(['id' => $definition['plugin'], 'label' => $definition['id'], 'label_display' => FALSE], $definition['settings']);
    $block = Block::load($definition['id']) ?: Block::create(['id' => $definition['id'], 'theme' => 'jomatex', 'plugin' => $definition['plugin']]);
    $block->set('region', $definition['region'])->set('weight', $definition['weight'])->set('settings', $settings)->set('visibility', $definition['visibility'] ?? [])->enable()->save();
  }
  $factory->getEditable('system.theme')->set('default', 'jomatex')->set('admin', 'claro')->save();
  $factory->getEditable('node.settings')->set('use_admin_theme', TRUE)->save();
  $factory->getEditable('system.site')->set('name', 'JOMATEX')->set('slogan', 'Artesanía textil de Puno')->set('page.front', '/node/' . $ids['inicio'])->save();
  $state->set('jomatex.portal.configured', TRUE);
}
\Drupal::service('router.builder')->rebuild();
echo "Portal preparado. Campo de contenido utilizado: $body_field\n";
echo "Abrir http://localhost:8080/\n";
