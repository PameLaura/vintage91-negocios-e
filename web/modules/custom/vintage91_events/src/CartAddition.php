<?php

namespace Drupal\vintage91_events;

use Drupal\commerce_product\Entity\ProductVariationInterface;

final class CartAddition {

  public static function add(ProductVariationInterface $variation, int $quantity, string $note = ''): void {
    $product = $variation->getProduct();
    $stores = $product->getStores();
    $store = reset($stores);
    if (!$store || !$product->access('view') || !$variation->access('view') || $quantity < 1 || $quantity > 99) {
      throw new \InvalidArgumentException('Presentación no disponible.');
    }
    $provider = \Drupal::service('commerce_cart.cart_provider');
    $manager = \Drupal::service('commerce_cart.cart_manager');
    $cart = $provider->getCart('default', $store) ?: $provider->createCart('default', $store);
    foreach ($cart->getItems() as $line) {
      if ((string) $line->getPurchasedEntityId() === (string) $variation->id() && (string) $line->get('field_v91_note')->value === $note) {
        $line->setQuantity((string) ((int) $line->getQuantity() + $quantity));
        $manager->updateOrderItem($cart, $line);
        return;
      }
    }
    $item = $manager->createOrderItem($variation, (string) $quantity);
    $label = $product->label() . ' · ' . $variation->label();
    $item->setTitle($note === '' ? $label : "$label · $note");
    $item->set('field_v91_note', $note);
    $manager->addOrderItem($cart, $item, FALSE);
  }

}

