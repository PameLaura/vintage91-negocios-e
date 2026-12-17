<?php

namespace Drupal\vintage91_events\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Url;

final class Dashboard {

  public function page(): array {
    $account = \Drupal::currentUser();
    $links = [
      ['Carta', 'Productos', 'Edita las fotos, los precios y las presentaciones de la carta.', '/admin/commerce/products'],
      ['Agenda', 'Eventos', 'Organiza fechas, programas y cupos.', '/admin/content?type=v91_event'],
      ['Locales', 'Sedes', 'Actualiza direcciones, horarios y mapas.', '/admin/content?type=v91_venue'],
      ['Ventas', 'Pedidos', 'Consulta los pedidos y actualiza su estado.', '/admin/commerce/orders'],
      ['Atención', 'Reservas de mesa', 'Revisa las solicitudes y confirma mesas.', '/admin/structure/webform/manage/v91_table/results/submissions'],
      ['Atención', 'Consultar DNI', 'Completa el nombre de una reserva con autorización del titular.', '/admin/vintage91/reservas/identidad'],
      ['Carta', 'Categorías', 'Organiza los platos y bebidas de la carta.', '/admin/structure/taxonomy/manage/v91_category/overview'],
      ['Equipo', 'Usuarios', 'Administra las cuentas y los roles de Drupal.', '/admin/people'],
      ['Comercio', 'Tiendas', 'Edita los datos comerciales de la tienda.', '/admin/commerce/config/stores'],
      ['Reparto', 'Métodos de envío', 'Administra las zonas y tarifas de entrega.', '/admin/commerce/shipping-methods'],
    ];
    $build = [
      '#theme' => 'vintage91_dashboard',
      '#cards' => [],
      '#create' => NULL,
      '#store' => Url::fromRoute('<front>')->toString(),
      '#n8n' => 'http://localhost:15678/',
    ];
    $cache = new CacheableMetadata();
    foreach ($links as [$section, $title, $description, $path]) {
      $url = Url::fromUserInput($path);
      if (!$url->isRouted()) {
        continue;
      }
      $access = $url->access($account, TRUE);
      $cache->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $build['#cards'][] = ['section' => $section, 'title' => $title, 'description' => $description, 'url' => $url->toString()];
      }
    }
    $create = Url::fromUserInput('/product/add/default');
    $access = $create->access($account, TRUE);
    $cache->addCacheableDependency($access);
    if ($access->isAllowed()) {
      $build['#create'] = $create->toString();
    }
    $cache->applyTo($build);
    return $build;
  }

}
