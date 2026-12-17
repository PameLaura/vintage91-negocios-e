<?php

namespace Drupal\vintage91_events\Controller;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Site\Settings;
use Drupal\vintage91_events\CartAddition;
use Drupal\vintage91_events\ChatContent;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class Chat {

  public function reply(Request $request): JsonResponse {
    if ($request->getContentTypeFormat() !== 'json') {
      return new JsonResponse(['error' => 'Formato de consulta no válido.'], 415);
    }
    $origin = $request->headers->get('Origin');
    if ($request->headers->get('Sec-Fetch-Site') === 'cross-site' || ($origin && $origin !== $request->getSchemeAndHttpHost())) {
      return new JsonResponse(['error' => 'Origen de consulta no válido.'], 403);
    }
    $raw = $request->getContent();
    $data = strlen($raw) <= 4096 ? json_decode($raw, TRUE) : NULL;
    $message = is_array($data) && is_string($data['message'] ?? NULL) ? trim($data['message']) : '';
    if ($message === '' || mb_strlen($message) > 300) {
      return new JsonResponse(['error' => 'Escribe una consulta de 1 a 300 caracteres.'], 400);
    }
    $flood = \Drupal::flood();
    $event = 'vintage91.chat';
    if (!$flood->isAllowed($event, 30, 300)) {
      return new JsonResponse(['error' => 'Has enviado varias consultas. Intenta de nuevo en unos minutos.'], 429);
    }
    $flood->register($event, 300);
    $query = $this->normalize($message);
    $storage = \Drupal::entityTypeManager()->getStorage('commerce_product');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'default')->condition('status', 1)->execute();
    $products = $storage->loadMultiple($ids);
    $product = $this->findProduct($query, $products);
    $order = preg_match('/^(?:por favor )?(?:yo )?(?:quiero|quisiera|agrega|agregame|anade|anademe|ponme|dame|pideme|me gustaria pedir)\s+/', $query, $intent);
    $question = preg_match('/\b(?:precio|cuanto|cuesta|saber|informacion|reservar|reserva|horario|cuando|donde|cual|cuales|ingredientes|lleva|contiene)\b/', $query);
    if ($order && !$question && ($product || preg_match('/\b(?:agrega|agregame|anade|anademe|ponme)\b/', $intent[0]))) {
      return $this->addToCart($product, substr($query, strlen($intent[0])), $message);
    }
    $previous = is_string($data['previous'] ?? NULL) ? mb_substr(trim($data['previous']), 0, 300) : '';
    $url = Settings::get('vintage91_n8n_chat_url', 'http://vintage91-n8n:5678/webhook/vintage91-chat');
    try {
      $response = \Drupal::httpClient()->post($url, [
        'json' => [
          'message' => $message,
          'previous' => $previous,
          'product' => $product ? $this->productPrices($product) : NULL,
          'catalog' => array_values(array_filter(array_map($this->productPrices(...), $products), static fn($item) => $item['options'])),
          'content' => ChatContent::details(),
        ],
        'connect_timeout' => 2, 'timeout' => 6, 'allow_redirects' => FALSE,
      ]);
      $reply = json_decode((string) $response->getBody(), TRUE, 16, JSON_THROW_ON_ERROR);
    }
    catch (GuzzleException | \JsonException) {
      return new JsonResponse(['error' => 'El chat no está disponible por el momento. Puedes consultar la carta y las reservas desde la página.'], 503);
    }
    if (!is_string($reply['answer'] ?? NULL) || mb_strlen($reply['answer']) > 1500) {
      return new JsonResponse(['error' => 'No pude responder esa consulta. Intenta de nuevo.'], 502);
    }
    $action = is_string($reply['action'] ?? NULL) ? $reply['action'] : NULL;
    $actions = array_values(array_intersect(
      ['story', 'menu', 'delivery', 'events', 'reservations', 'venues', 'cart'],
      is_array($reply['actions'] ?? NULL) ? array_filter($reply['actions'], 'is_string') : [],
    ));
    return $this->answer($reply['answer'], $action, FALSE, $actions);
  }

  private function addToCart(?ProductInterface $product, string $query, string $original): JsonResponse {
    $query = preg_replace('/^(?:agregar|anadir|pedir|comprar)\s+/', '', $query);
    if (!$product) {
      return $this->answer('No pude identificar un solo producto. Escribe su nombre tal como aparece en la carta. Por ejemplo: «Agrega dos pizzas hawaianas medianas».', 'menu');
    }
    if (preg_match('/\b(?:sin|extra|aparte|poco|quita)\b/', $query)) {
      return $this->answer('Para indicar cambios o extras, abre el detalle del producto y escríbelos en el campo Indicaciones.', 'menu');
    }
    $numbers = ['un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10];
    $first = explode(' ', $query)[0];
    $quantity = ctype_digit($first) ? (int) $first : ($numbers[$first] ?? 1);
    if ($quantity < 1 || $quantity > 20 || preg_match('/^(?:quiero|quisiera|agrega|agregame|anade|anademe|ponme|dame)\s+-\d/i', trim($original))) {
      return $this->answer('Puedo agregar de 1 a 20 unidades por mensaje.', 'menu');
    }

    $variants = $this->availableVariations($product);
    if (!$variants) {
      return $this->answer('Ese producto no tiene presentaciones disponibles en este momento.', 'menu');
    }
    $words = array_map(static fn($word) => strlen($word) > 4 ? rtrim($word, 's') : $word, explode(' ', $query));
    $request = ' ' . implode(' ', $words) . ' ';
    $chosen = array_filter($variants, function ($variant) use ($request): bool {
      $label = $this->normalize($variant->label());
      return $label !== '' && str_contains($request, ' ' . $label . ' ');
    });
    if (count($chosen) > 1) {
      return $this->answer('Encontré más de una presentación. Indica una sola presentación por pedido.', 'menu');
    }
    if (!$chosen && preg_match('/\b(?:personal(?:es)?|medianas?|grandes?|familiar(?:es)?|individual(?:es)?|jarra|copa|botella)\b/', $query)) {
      return $this->answer('Esa presentación no está disponible para ' . $product->label() . '. Revisa las opciones en la carta.', 'menu');
    }
    usort($variants, static fn($a, $b) => $a->getPrice()->compareTo($b->getPrice()));
    $variation = $chosen ? reset($chosen) : reset($variants);
    try {
      CartAddition::add($variation, $quantity);
    }
    catch (\InvalidArgumentException) {
      return $this->answer('La presentación ya no está disponible.', 'menu');
    }
    $total = $variation->getPrice()->multiply((string) $quantity);
    $presentation = $variation->label() !== $product->label() ? ' · ' . $variation->label() : '';
    $price = number_format((float) $total->getNumber(), 2, '.', '');
    return $this->answer("Agregué $quantity × " . $product->label() . "$presentation a tu pedido por S/ $price.", 'cart', TRUE);
  }

  private function normalize(string $value): string {
    $value = \Drupal::transliteration()->transliterate(mb_strtolower($value), 'es');
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $value));
  }

  private function findProduct(string $query, array $products): ?ProductInterface {
    $exact = [];
    $near = [];
    $terms = explode(' ', $query);
    foreach ($products as $product) {
      $title = $this->normalize($product->label());
      if (str_contains(' ' . $query . ' ', ' ' . $title . ' ')) {
        $exact[$title] = $product;
        continue;
      }
      foreach (explode(' ', $title) as $word) {
        if (strlen($word) < 5 || in_array($word, ['pizza', 'alitas', 'hamburguesa', 'bebida', 'coctel'], TRUE)) {
          continue;
        }
        foreach ($terms as $term) {
          if (strlen($term) < 5) {
            continue;
          }
          $distance = levenshtein(rtrim($term, 's'), rtrim($word, 's'));
          if ($distance <= (strlen($word) >= 7 ? 2 : 1)) {
            $near[$distance][$product->id()] = $product;
          }
        }
      }
    }
    if ($exact) {
      foreach (array_keys($exact) as $title) {
        foreach (array_keys($exact) as $other) {
          if ($title !== $other && str_contains(' ' . $other . ' ', ' ' . $title . ' ')) {
            unset($exact[$title]);
            break;
          }
        }
      }
      return count($exact) === 1 ? reset($exact) : NULL;
    }
    ksort($near);
    $matches = reset($near);
    return $matches && count($matches) === 1 ? reset($matches) : NULL;
  }

  private function availableVariations(ProductInterface $product): array {
    return array_values(array_filter($product->getVariations(), static function ($variation): bool {
      return $variation->get('status')->value && $variation->access('view') && $variation->getPrice()?->getCurrencyCode() === 'PEN';
    }));
  }

  private function productPrices(ProductInterface $product): array {
    $options = [];
    foreach ($this->availableVariations($product) as $variant) {
      $options[] = ['title' => $variant->label(), 'price' => number_format((float) $variant->getPrice()->getNumber(), 2, '.', '')];
    }
    return [
      'title' => $product->label(),
      'category' => $product->get('field_v91_category')->entity?->label(),
      'description' => ChatContent::plain($product->get('field_v91_long')->value ?: $product->get('field_v91_short')->value),
      'ingredients' => array_map(static fn($item) => ChatContent::plain($item['value']), $product->get('field_v91_ingredients')->getValue()),
      'options' => $options,
    ];
  }

  private function answer(string $message, ?string $action, bool $cartChanged = FALSE, array $actions = []): JsonResponse {
    return new JsonResponse([
      'answer' => $message, 'action' => $action, 'actions' => $actions, 'cart_changed' => $cartChanged,
    ], 200, ['Cache-Control' => 'no-store']);
  }

}

