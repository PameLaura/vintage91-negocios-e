<?php

namespace Drupal\vintage91_events;

use Drupal\webform\Entity\Webform;

/**
 * Collects the public business information used by the chat.
 */
final class ChatContent {

  public static function details(): array {
    $manager = \Drupal::entityTypeManager();
    $nodes = $manager->getStorage('node');
    $venueIds = $nodes->getQuery()->accessCheck(TRUE)->condition('type', 'v91_venue')
      ->condition('status', 1)->sort('title')->execute();
    $venues = [];
    foreach ($nodes->loadMultiple($venueIds) as $venue) {
      $address = self::plain($venue->get('field_v91_address')->value);
      $venues[$venue->id()] = [
        'name' => $venue->label(),
        'address' => $address && !str_contains(mb_strtolower($address), 'dirección de ejemplo') ? $address : 'Dirección por confirmar',
        'schedule' => $venue->get('field_v91_schedule')->value,
      ];
    }

    $now = \Drupal::time()->getRequestTime();
    $localNow = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone('America/Lima'));
    $eventIds = $nodes->getQuery()->accessCheck(TRUE)->condition('type', 'v91_event')
      ->condition('status', 1)->condition('field_v91_datetime.value', gmdate('Y-m-d\TH:i:s', $now), '>=')
      ->sort('field_v91_datetime.value')->sort('nid')->execute();
    $formatter = \Drupal::service('date.formatter');
    $events = [];
    foreach ($nodes->loadMultiple($eventIds) as $event) {
      $date = strtotime($event->get('field_v91_datetime')->value . ' UTC');
      $price = (float) $event->get('field_v91_price')->value;
      $program = [];
      foreach ($event->get('field_v91_program')->referencedEntities() as $activity) {
        $time = self::plain($activity->get('field_v91_time')->value);
        $name = self::plain($activity->get('field_v91_activity')->value);
        if ($name !== '') {
          $program[] = trim($time . ' ' . $name);
        }
      }
      $events[] = [
        'day_key' => $formatter->format($date, 'custom', 'Y-m-d', 'America/Lima'),
        'program' => $program,
        'name' => $event->label(),
        'date' => mb_strtolower($formatter->format($date, 'custom', 'l j \d\e F \d\e Y', 'America/Lima', 'es')),
        'time' => $formatter->format($date, 'custom', 'H:i', 'America/Lima'),
        'venue' => $venues[$event->get('field_v91_venue')->target_id]['name'] ?? NULL,
        'summary' => self::plain($event->get('field_v91_short')->value),
        'price' => $price ? 'S/ ' . number_format($price, 2, '.', '') : 'Entrada libre',
        'remaining' => (int) $event->get('field_v91_available')->value,
      ];
    }

    $shipping = [];
    foreach ($manager->getStorage('commerce_shipping_method')->loadByProperties(['status' => TRUE]) as $method) {
      $plugin = $method->getPlugin();
      $config = $plugin->getConfiguration();
      $rate = $plugin->getPluginId() === 'flat_rate' ? ($config['rate_amount'] ?? []) : [];
      $conditions = $method->get('conditions')->getValue();
      $minimum = NULL;
      if (count($conditions) === 1) {
        $condition = reset($conditions);
        $settings = $condition['target_plugin_configuration'] ?? [];
        if (($condition['target_plugin_id'] ?? '') === 'order_total_price'
            && ($settings['operator'] ?? '') === '>=' && ($settings['type'] ?? '') === 'subtotal'
            && ($settings['amount']['currency_code'] ?? '') === 'PEN') {
          $minimum = number_format((float) $settings['amount']['number'], 2, '.', '');
        }
      }
      $shipping[] = [
        'name' => self::plain($method->label()),
        'description' => self::plain($config['rate_description'] ?? ''),
        'price' => ($rate['currency_code'] ?? '') === 'PEN' ? number_format((float) $rate['number'], 2, '.', '') : NULL,
        'minimum' => $minimum,
        'conditional' => (bool) $conditions && $minimum === NULL,
      ];
    }

    $payments = [];
    foreach ($manager->getStorage('commerce_payment_gateway')->loadByProperties(['status' => TRUE]) as $gateway) {
      $payments[] = self::plain($gateway->getPlugin()->getDisplayLabel());
    }
    return [
      'today' => $localNow->format('Y-m-d'),
      'tomorrow' => $localNow->modify('+1 day')->format('Y-m-d'),
      'venues' => array_values($venues), 'events' => $events, 'shipping' => $shipping,
      'payments' => array_values(array_unique($payments)),
      'reservations_open' => Webform::load('v91_table')?->isOpen() ?? FALSE,
    ];
  }

  public static function plain(?string $text): string {
    return mb_substr(trim(strip_tags($text ?? '')), 0, 450);
  }

}
