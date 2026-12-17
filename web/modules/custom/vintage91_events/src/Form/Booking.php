<?php

namespace Drupal\vintage91_events\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Booking extends FormBase {

  public function getFormId(): string {
    return 'vintage91_event_booking';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    if (!$node || $node->bundle() !== 'v91_event') {
      throw new NotFoundHttpException();
    }
    $form_state->set('event', $node->id());
    $remaining = (int) $node->get('field_v91_available')->value;
    $price = (float) $node->get('field_v91_price')->value;
    $form['#cache']['max-age'] = 0;
    $form['#attributes']['class'][] = 'v91-booking';
    $form['#attributes']['data-unit-price'] = (string) $price;
    $form['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $node->label()];
    $form['description'] = ['#plain_text' => $node->get('field_v91_long')->value];
    $date = new \DateTimeImmutable($node->get('field_v91_datetime')->value, new \DateTimeZone('UTC'));
    $form['meta'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $date->setTimezone(new \DateTimeZone('America/Lima'))->format('d/m/Y H:i') . ' · ' . $node->get('field_v91_venue')->entity?->label()];
    $program = [];
    foreach ($node->get('field_v91_program')->referencedEntities() as $activity) {
      $program[] = ['#plain_text' => $activity->get('field_v91_time')->value . ' · ' . $activity->get('field_v91_activity')->value];
    }
    if ($program) {
      $form['program'] = ['#theme' => 'item_list', '#title' => 'Programa', '#items' => $program];
    }
    if (!$remaining || $date->getTimestamp() <= time()) {
      $form['closed'] = ['#plain_text' => $remaining ? 'Evento finalizado' : 'Agotado'];
      return $form;
    }
    $form['availability'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => "$remaining cupos disponibles"];
    $form['name'] = ['#type' => 'textfield', '#title' => 'Nombre', '#required' => TRUE, '#maxlength' => 120];
    $form['phone'] = ['#type' => 'tel', '#title' => 'Teléfono', '#required' => TRUE, '#maxlength' => 30];
    $form['people'] = ['#type' => 'number', '#title' => 'Personas', '#required' => TRUE, '#min' => 1, '#max' => $remaining, '#step' => 1, '#default_value' => 1];
    $form['total'] = ['#type' => 'html_tag', '#tag' => 'output', '#attributes' => ['class' => ['v91-form-total']], '#value' => $price ? 'S/ ' . number_format($price, 2) : 'Entrada libre'];
    $form['submit'] = ['#type' => 'submit', '#value' => 'Confirmar reserva'];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!preg_match('/^[+0-9 ()-]{7,30}$/', trim($form_state->getValue('phone', '')))) {
      $form_state->setErrorByName('phone', 'Escribe un número de teléfono válido.');
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = (int) $form_state->get('event');
    $people = (int) $form_state->getValue('people');
    $lock = \Drupal::lock();
    $key = "vintage91.event.$id";
    if (!$lock->acquire($key, 60.0)) {
      $this->messenger()->addWarning('Hay otra reserva en curso. Intenta nuevamente.');
      return;
    }
    try {
      $database = \Drupal::database();
      $transaction = $database->startTransaction();
      try {
        $storage = \Drupal::entityTypeManager()->getStorage('node');
        $node = $storage->loadUnchanged($id);
        $date = $node ? strtotime($node->get('field_v91_datetime')->value . ' UTC') : 0;
        $remaining = $node ? (int) $node->get('field_v91_available')->value : 0;
        if (!$node || !$node->isPublished() || $date <= time() || $people < 1 || $people > $remaining) {
          $this->messenger()->addWarning('La disponibilidad cambió. Revisa los cupos y vuelve a intentar.');
          return;
        }
        $reservation = $database->insert('v91_event_booking')->fields([
          'event' => $id,
          'name' => trim($form_state->getValue('name')),
          'phone' => trim($form_state->getValue('phone')),
          'people' => $people,
          'created' => time(),
        ])->execute();
        $node->set('field_v91_available', $remaining - $people)->save();
        unset($transaction);
      }
      catch (\Throwable $error) {
        $transaction->rollBack();
        throw $error;
      }
      $code = 'V91-' . str_pad((string) $reservation, 4, '0', STR_PAD_LEFT);
      $this->messenger()->addStatus("Reserva confirmada. Tu código es $code.");
      $form_state->setRedirect('vintage91_events.home', [], ['fragment' => 'eventos']);
    }
    finally {
      $lock->release($key);
    }
  }

}

