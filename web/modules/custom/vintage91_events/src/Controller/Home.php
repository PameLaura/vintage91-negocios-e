<?php

namespace Drupal\vintage91_events\Controller;

use Drupal\Core\Url;
use Drupal\vintage91_events\ProductPhoto;
use Drupal\webform\Entity\Webform;

final class Home {

  public function page(): array {
    $manager = \Drupal::entityTypeManager();
    $terms = $manager->getStorage('taxonomy_term')->loadTree('v91_category');
    $products = [];
    $productStorage = $manager->getStorage('commerce_product');
    $ids = $productStorage->getQuery()->accessCheck(TRUE)->condition('type', 'default')->condition('status', TRUE)->sort('product_id')->execute();
    foreach ($productStorage->loadMultiple($ids) as $product) {
      $prices = [];
      foreach ($product->getVariations() as $variation) {
        if ($variation->get('status')->value && $variation->getPrice()) {
          $prices[$variation->id()] = (float) $variation->getPrice()->getNumber();
        }
      }
      if (!$prices) {
        continue;
      }
      asort($prices, SORT_NUMERIC);
      $quickId = array_key_first($prices);
      $quickLabel = $manager->getStorage('commerce_product_variation')->load($quickId)?->label() ?? '';
      $uri = ProductPhoto::uri($product);
      $photo = $uri ? \Drupal::service('file_url_generator')->generateString($uri) : NULL;
      $products[] = [
        'photo' => $photo, 'quick_id' => $quickId, 'quick_label' => $quickLabel,
        'name' => $product->label(), 'category' => $product->get('field_v91_category')->target_id,
        'summary' => $product->get('field_v91_short')->value, 'badge' => $product->get('field_v91_badge')->value,
        'price' => number_format(min($prices), 2), 'multiple' => count($prices) > 1,
        'url' => Url::fromRoute('vintage91_events.product', ['commerce_product' => $product->id()])->toString(),
      ];
    }

    $populated = array_fill_keys(array_column($products, 'category'), TRUE);
    $terms = array_filter($terms, static fn($term) => isset($populated[$term->tid]));

    $nodes = $manager->getStorage('node');
    $venueIds = $nodes->getQuery()->accessCheck(TRUE)->condition('type', 'v91_venue')->condition('status', 1)->sort('nid')->execute();
    $venues = [];
    foreach ($nodes->loadMultiple($venueIds) as $venue) {
      $venues[] = [
        'name' => $venue->label(), 'address' => $venue->get('field_v91_address')->value,
        'schedule' => $venue->get('field_v91_schedule')->value,
        'map' => !$venue->get('field_v91_map')->isEmpty() ? $venue->get('field_v91_map')->first()->getUrl()->toString() : NULL,
      ];
    }
    $events = [];
    $eventIds = $nodes->getQuery()->accessCheck(TRUE)->condition('type', 'v91_event')->condition('status', 1)
      ->condition('field_v91_datetime.value', gmdate('Y-m-d\\TH:i:s'), '>=')->sort('field_v91_datetime.value')->execute();
    $formatter = \Drupal::service('date.formatter');
    foreach ($nodes->loadMultiple($eventIds) as $node) {
      $date = strtotime($node->get('field_v91_datetime')->value . ' UTC');
      $kind = $node->get('field_v91_kind')->value;
      $amount = (float) $node->get('field_v91_price')->value;
      $events[] = [
        'name' => $node->label(), 'kind' => $kind, 'type' => ['musica' => 'Música', 'show' => 'Show', 'cena' => 'Cena'][$kind],
        'summary' => $node->get('field_v91_short')->value,
        'day' => $formatter->format($date, 'custom', 'd', 'America/Lima', 'es'),
        'month' => $formatter->format($date, 'custom', 'M · D', 'America/Lima', 'es'),
        'time' => $formatter->format($date, 'custom', 'H:i', 'America/Lima'),
        'price' => $amount ? 'S/ ' . number_format($amount, 2) : 'Entrada libre',
        'remaining' => (int) $node->get('field_v91_available')->value, 'capacity' => (int) $node->get('field_v91_capacity')->value,
        'url' => Url::fromRoute('vintage91_events.book', ['node' => $node->id()])->toString(),
      ];
    }
    $webform = Webform::load('v91_table');
    $reservation = $webform->getSubmissionForm();
    return [
      '#theme' => 'vintage91_home',
      '#categories' => $terms,
      '#products' => $products,
      '#events' => $events,
      '#venues' => $venues,
      '#zones' => [
        ['name' => 'Centro', 'price' => '3.00', 'time' => '25–35 min'],
        ['name' => 'Norte', 'price' => '5.00', 'time' => '35–45 min'],
        ['name' => 'Sur', 'price' => '5.00', 'time' => '35–45 min'],
      ],
      '#reservation' => $reservation,
      '#cache' => ['max-age' => 0],
    ];
  }

}

