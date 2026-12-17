<?php

namespace Drupal\vintage91_events;

use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\webform\Entity\Webform;
use Symfony\Component\Yaml\Yaml;

final class Setup {

  public static function install(): void {
    $display = \Drupal::service('entity_display.repository');
    if (!Vocabulary::load('v91_category')) {
      Vocabulary::create(['vid' => 'v91_category', 'name' => 'Categoría de carta'])->save();
      foreach (['Platos', 'Cócteles', 'Cervezas', 'Postres'] as $weight => $name) {
        Term::create(['vid' => 'v91_category', 'name' => $name, 'weight' => $weight])->save();
      }
    }
    foreach (['v91_venue' => 'Sede', 'v91_event' => 'Evento'] as $id => $label) {
      if (!NodeType::load($id)) { NodeType::create(['type' => $id, 'name' => $label, 'display_submitted' => FALSE])->save(); }
    }
    if (!ParagraphsType::load('v91_program')) { ParagraphsType::create(['id' => 'v91_program', 'label' => 'Actividad del programa'])->save(); }
    self::field('paragraph', 'v91_program', 'field_v91_time', 'Hora', 'string', TRUE);
    self::field('paragraph', 'v91_program', 'field_v91_activity', 'Actividad', 'string', TRUE);
    self::field('node', 'v91_venue', 'field_v91_address', 'Dirección', 'string', TRUE);
    self::field('node', 'v91_venue', 'field_v91_schedule', 'Horario', 'string', TRUE);
    self::field('node', 'v91_venue', 'field_v91_map', 'Cómo llegar', 'link');
    self::field('node', 'v91_event', 'field_v91_datetime', 'Fecha y hora', 'datetime', TRUE, ['datetime_type' => 'datetime']);
    self::field('node', 'v91_event', 'field_v91_kind', 'Tipo', 'list_string', TRUE, ['allowed_values' => ['musica' => 'Música', 'show' => 'Show', 'cena' => 'Cena']]);
    self::field('node', 'v91_event', 'field_v91_short', 'Descripción corta', 'string', TRUE);
    self::field('node', 'v91_event', 'field_v91_long', 'Descripción larga', 'string_long', TRUE);
    self::field('node', 'v91_event', 'field_v91_price', 'Precio por persona (S/)', 'decimal', TRUE, ['precision' => 10, 'scale' => 2], [], 1, ['min' => 0]);
    self::field('node', 'v91_event', 'field_v91_capacity', 'Cupos totales', 'integer', TRUE, [], [], 1, ['min' => 1]);
    self::field('node', 'v91_event', 'field_v91_available', 'Cupos disponibles', 'integer', TRUE, [], [], 1, ['min' => 0]);
    self::field('node', 'v91_event', 'field_v91_venue', 'Sede', 'entity_reference', TRUE, ['target_type' => 'node'], ['target_bundles' => ['v91_venue' => 'v91_venue']]);
    self::field('node', 'v91_event', 'field_v91_program', 'Programa', 'entity_reference_revisions', FALSE, ['target_type' => 'paragraph'], ['target_bundles' => ['v91_program' => 'v91_program']], -1, [], 'paragraphs');

    self::field('commerce_product', 'default', 'field_v91_category', 'Categoría', 'entity_reference', TRUE, ['target_type' => 'taxonomy_term'], ['target_bundles' => ['v91_category' => 'v91_category']]);
    self::field('commerce_product', 'default', 'field_v91_short', 'Descripción corta', 'string', TRUE);
    self::field('commerce_product', 'default', 'field_v91_long', 'Descripción larga', 'string_long', TRUE);
    self::field('commerce_product', 'default', 'field_v91_ingredients', 'Ingredientes', 'string', FALSE, [], [], -1);
    self::productImage();
    self::field('commerce_product', 'default', 'field_v91_badge', 'Etiqueta', 'list_string', FALSE, ['allowed_values' => ['Casa' => 'Casa', 'Favorito' => 'Favorito']]);
    self::field('commerce_product_variation', 'default', 'field_v91_detail', 'Detalle de porción', 'string');
    if (!\Drupal\commerce_order\Entity\OrderItemType::load('default')) {
      \Drupal\commerce_order\Entity\OrderItemType::create([
        'id' => 'default', 'label' => 'Default', 'purchasableEntityType' => 'commerce_product_variation', 'orderType' => 'default',
      ])->save();
    }
    self::field('commerce_order_item', 'default', 'field_v91_note', 'Indicaciones', 'string');
    $display->getViewDisplay('commerce_order_item', 'default')->setComponent('field_v91_note', ['type' => 'string'])->save();
    \Drupal::configFactory()->getEditable('commerce_product.commerce_product_variation_type.default')->set('generateTitle', FALSE)->save();
    \Drupal::service('commerce_price.currency_importer')->import('PEN');
    PaymentGateway::create([
      'id' => 'v91_manual',
      'label' => 'Contra entrega',
      'plugin' => 'manual',
      'status' => TRUE,
      'configuration' => ['display_label' => 'Contra entrega', 'mode' => 'test', 'instructions' => 'Paga al recibir o recoger tu pedido.'],
    ])->save();
    self::cartNotes();
    Shipping::configure();
    self::webform();
    self::owner();
  }

  public static function cartNotes(): void {
    foreach (['commerce_cart_form', 'commerce_checkout_order_summary'] as $id) {
      $view = \Drupal\views\Entity\View::load($id);
      if (!$view) {
        continue;
      }
      $displays = $view->get('display');
      $fields = &$displays['default']['display_options']['fields'];
      if (!isset($fields['purchased_entity'])) {
        continue;
      }
      $note = [
        'id' => 'field_v91_note', 'table' => 'commerce_order_item__field_v91_note',
        'field' => 'field_v91_note', 'relationship' => 'order_items',
        'plugin_id' => 'field', 'label' => 'Indicaciones', 'type' => 'string', 'hide_empty' => TRUE,
      ];
      $ordered = [];
      foreach ($fields as $fieldId => $field) {
        $ordered[$fieldId] = $field;
        if ($fieldId === 'purchased_entity') {
          $ordered['field_v91_note'] = $note;
        }
      }
      $fields = $ordered;
      $view->set('display', $displays)->save();
    }
  }

  public static function productImage(): void {
    self::field(
      'commerce_product', 'default', 'field_v91_image', 'Foto del producto', 'image',
      FALSE, ['uri_scheme' => 'public'], [], 1,
      ['file_directory' => 'productos', 'file_extensions' => 'png jpg jpeg webp', 'max_filesize' => '5 MB', 'alt_field' => TRUE, 'alt_field_required' => TRUE],
      'image_image',
    );
  }

  private static function field(string $entity, string $bundle, string $name, string $label, string $type, bool $required = FALSE, array $storage = [], array $handler = [], int $count = 1, array $settings = [], ?string $widget = NULL): void {
    if (!FieldStorageConfig::loadByName($entity, $name)) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => $entity, 'type' => $type, 'settings' => $storage, 'cardinality' => $count])->save();
    }
    if ($handler) {
      $settings['handler_settings'] = $handler;
    }
    if (FieldConfig::loadByName($entity, $bundle, $name)) { return; }
    FieldConfig::create([
      'entity_type' => $entity, 'bundle' => $bundle, 'field_name' => $name,
      'label' => $label, 'required' => $required, 'settings' => $settings,
    ])->save();
    \Drupal::service('entity_display.repository')->getFormDisplay($entity, $bundle)
      ->setComponent($name, $widget ? ['type' => $widget] : [])->save();
  }

  private static function webform(): void {
    $element = static fn(string $type, string $title, array $extra = []) => ['#type' => $type, '#title' => $title, '#required' => TRUE] + $extra;
    $elements = [
      'nombre' => $element('textfield', 'Nombre'),
      'telefono' => $element('tel', 'Teléfono'),
      'sede' => $element('entity_select', 'Sede', ['#target_type' => 'node', '#selection_settings' => ['target_bundles' => ['v91_venue' => 'v91_venue']]]),
      'personas' => $element('select', 'Personas', ['#options' => array_combine(range(1, 10), range(1, 10))]),
      'fecha' => $element('date', 'Fecha', ['#date_date_min' => 'today']),
      'hora' => $element('select', 'Hora', ['#options' => array_combine($hours = ['13:00', '14:00', '19:00', '20:00', '21:00', '22:00'], $hours)]),
      'ocasion' => $element('select', 'Ocasión', ['#options' => array_combine($options = ['Visita normal', 'Cumpleaños', 'Aniversario', 'Reunión de amigos', 'Evento de empresa'], $options)]),
      'estado' => ['#type' => 'select', '#title' => 'Estado', '#options' => ['pending' => 'Pendiente', 'confirmed' => 'Confirmada', 'cancelled' => 'Cancelada'], '#default_value' => 'pending', '#access_create_roles' => ['administrator', 'v91_owner'], '#access_update_roles' => ['administrator', 'v91_owner'], '#access_view_roles' => ['administrator', 'v91_owner']],
    ];
    $form = Webform::create([
      'id' => 'v91_table', 'title' => 'Reserva tu mesa', 'status' => 'open',
      'elements' => Yaml::dump($elements, 8),
      'settings' => [
        'confirmation_type' => 'message',
        'confirmation_message' => 'Solicitud recibida para [webform_submission:values:personas] personas, el [webform_submission:values:fecha] a las [webform_submission:values:hora]. Te contactaremos para confirmar.',
      ],
    ]);
    $form->addWebformHandler(\Drupal::service('plugin.manager.webform.handler')->createInstance('email', [
      'id' => 'email', 'handler_id' => 'v91_admin_email', 'label' => 'Aviso al administrador',
      'status' => TRUE, 'settings' => [
        'to_mail' => '[site:mail]', 'from_mail' => '[site:mail]',
        'subject' => 'Vintage 91: nueva reserva de mesa', 'body' => '[webform_submission:values]',
      ],
    ]));
    $form->save();
  }

  private static function owner(): void {
    $role = Role::create(['id' => 'v91_owner', 'label' => 'Administrador del restobar']);
    foreach ([
      'access vintage91 dashboard', 'access toolbar', 'access administration pages', 'access content overview', 'view the administration theme',
      'access commerce administration pages', 'access commerce_product overview',
      'create default commerce_product', 'update any default commerce_product',
      'administer commerce_shipping_method', 'access commerce_order overview', 'view commerce_order', 'update commerce_order',
      'view any webform submission', 'edit any webform submission',
      'create v91_event content', 'edit any v91_event content',
      'create v91_venue content', 'edit any v91_venue content',
    ] as $permission) {
      if (isset(\Drupal::service('user.permissions')->getPermissions()[$permission])) {
        $role->grantPermission($permission);
      }
    }
    $role->save();
  }

}

