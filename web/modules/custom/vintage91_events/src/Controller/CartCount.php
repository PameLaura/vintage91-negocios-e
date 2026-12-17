<?php

namespace Drupal\vintage91_events\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;

final class CartCount {

  public function count(): JsonResponse {
    $quantity = 0;
    foreach (\Drupal::service('commerce_cart.cart_provider')->getCarts() as $cart) {
      foreach ($cart->getItems() as $item) {
        $quantity += (int) $item->getQuantity();
      }
    }
    return new JsonResponse(['quantity' => $quantity], 200, ['Cache-Control' => 'private, no-store']);
  }

}

