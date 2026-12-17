<?php

namespace Drupal\vintage91_events;

use Drupal\commerce_product\Entity\ProductInterface;

final class ProductPhoto {

  public static function uri(ProductInterface $product): ?string {
    if ($product->hasField('field_v91_image') && ($file = $product->get('field_v91_image')->entity)) {
      return $file->getFileUri();
    }
    $photo = $product->hasField('field_v91_photo') ? $product->get('field_v91_photo')->value : '';
    return ctype_digit((string) $photo)
      ? \Drupal::service('extension.list.module')->getPath('vintage91_events') . '/assets/products/' . $photo . '.jpg'
      : NULL;
  }

}
