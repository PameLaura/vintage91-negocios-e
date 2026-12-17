<?php

namespace Drupal\vintage91_events\Form;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\vintage91_events\CartAddition;
use Drupal\vintage91_events\ProductPhoto;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Dish extends FormBase {

  public function getFormId(): string {
    return 'vintage91_dish';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?ProductInterface $commerce_product = NULL): array {
    if (!$commerce_product || !$commerce_product->hasField('field_v91_long')) {
      throw new NotFoundHttpException();
    }
    $product = $commerce_product;
    $form_state->set('product', $product->id());
    $form['#attributes']['class'][] = 'v91-dish';
    $form['category'] = ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['v91-cap']], '#value' => $product->get('field_v91_category')->entity?->label() ?? 'Carta'];
    $form['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $product->label()];
    if ($photo = ProductPhoto::uri($product)) {
      $form['photo'] = [
        '#theme' => 'image',
        '#uri' => $photo,
        '#alt' => 'Foto referencial de ' . $product->label(),
        '#width' => 720,
        '#height' => 405,
        '#attributes' => ['class' => ['v91-dish-photo']],
      ];
    }
    $form['description'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $product->get('field_v91_long')->value];
    $form['ingredients'] = ['#theme' => 'item_list', '#title' => 'Ingredientes', '#items' => array_map(static fn($item) => ['#plain_text' => $item['value']], $product->get('field_v91_ingredients')->getValue()), '#attributes' => ['class' => ['v91-chips']]];
    $options = [];
    $prices = [];
    foreach ($product->getVariations() as $variation) {
      if ($variation->get('status')->value && $variation->getPrice() && $variation->access('view')) {
        $id = $variation->id();
        $price = $variation->getPrice()->getNumber();
        $options[$id] = $variation->label() . ' · ' . $variation->get('field_v91_detail')->value . ' · S/ ' . number_format((float) $price, 2);
        $prices[$id] = $price;
      }
    }
    if (!$options) {
      $form['unavailable'] = ['#plain_text' => 'Producto sin disponibilidad.'];
      return $form;
    }
    $form['#attributes']['data-prices'] = json_encode($prices, JSON_THROW_ON_ERROR);
    $form['variation'] = ['#type' => 'radios', '#title' => 'Elige tu porción', '#options' => $options, '#required' => TRUE, '#default_value' => array_key_first($options)];
    $form['note'] = ['#type' => 'textfield', '#title' => 'Indicaciones', '#placeholder' => 'Por ejemplo, sin cebolla', '#maxlength' => 255];
    $form['quantity'] = ['#type' => 'number', '#title' => 'Cantidad', '#required' => TRUE, '#min' => 1, '#max' => 99, '#step' => 1, '#default_value' => 1];
    $form['submit'] = ['#type' => 'submit', '#value' => 'Agregar · S/ ' . number_format((float) reset($prices), 2)];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $entities = \Drupal::entityTypeManager();
    $variation = $entities->getStorage('commerce_product_variation')->load($form_state->getValue('variation'));
    if (!$variation || !$variation->get('status')->value || (string) $variation->getProductId() !== (string) $form_state->get('product')) {
      $this->messenger()->addWarning('La presentación ya no está disponible.');
      return;
    }
    try {
      CartAddition::add($variation, (int) $form_state->getValue('quantity'), trim($form_state->getValue('note', '')));
    }
    catch (\InvalidArgumentException) {
      $this->messenger()->addWarning('La presentación ya no está disponible.');
      return;
    }
    $this->added($form_state);
  }

  private function added(FormStateInterface $form_state): void {
    $this->messenger()->addStatus('Producto agregado a tu pedido.');
    $form_state->setRedirect('vintage91_events.home', [], ['fragment' => 'carta']);
  }

}

