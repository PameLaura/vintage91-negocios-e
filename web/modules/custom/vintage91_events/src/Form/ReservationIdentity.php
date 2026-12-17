<?php

namespace Drupal\vintage91_events\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Site\Settings;

/**
 * Staff-only identity lookup for an authorized reservation.
 */
final class ReservationIdentity extends FormBase {

  public function getFormId(): string {
    return 'vintage91_reservation_identity';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#cache']['max-age'] = 0;
    $form['intro'] = ['#plain_text' => $this->t('Consulta el DNI únicamente con autorización del titular para atender su reserva.')];
    $form['dni'] = [
      '#type' => 'textfield',
      '#title' => $this->t('DNI del titular'),
      '#required' => TRUE,
      '#maxlength' => 8,
      '#attributes' => ['inputmode' => 'numeric', 'pattern' => '[0-9]{8}', 'autocomplete' => 'off'],
    ];
    $form['consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('El titular autorizó esta consulta.'),
      '#required' => TRUE,
    ];
    $form['submit'] = ['#type' => 'submit', '#value' => $this->t('Consultar')];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!preg_match('/^[0-9]{8}$/D', (string) $form_state->getValue('dni'))) {
      $form_state->setErrorByName('dni', $this->t('Ingresa un DNI de 8 dígitos.'));
    }
    if (!Settings::get('vintage91_apiperu_token')) {
      $form_state->setErrorByName('dni', $this->t('La consulta todavía no está configurada.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $uid = (string) $this->currentUser()->id();
    $flood = \Drupal::service('flood');
    if (!$flood->isAllowed('vintage91.dni_lookup', 10, 3600, $uid)) {
      $this->messenger()->addError($this->t('Límite de consultas alcanzado. Intenta más tarde.'));
      $form_state->setRebuild();
      return;
    }
    $flood->register('vintage91.dni_lookup', 3600, $uid);
    try {
      $response = \Drupal::httpClient()->post('https://api.apiperu.pe/dni', [
        'headers' => ['Authorization' => 'Bearer ' . Settings::get('vintage91_apiperu_token'), 'Accept' => 'application/json'],
        'json' => ['dni' => (string) $form_state->getValue('dni')],
        'timeout' => 10,
        'http_errors' => FALSE,
        'allow_redirects' => FALSE,
      ]);
      $body = json_decode((string) $response->getBody(), TRUE);
      $data = $body['data'] ?? [];
      if ($response->getStatusCode() !== 200 || empty($body['success']) || empty($data['nombres']) || (string) ($data['numero'] ?? '') !== (string) $form_state->getValue('dni')) {
        $this->messenger()->addWarning($this->t('No se pudo obtener el nombre. Puedes ingresarlo manualmente en la reserva.'));
      }
      else {
        $name = trim((string) $data['nombres'] . ' ' . (string) ($data['apellido_paterno'] ?? '') . ' ' . (string) ($data['apellido_materno'] ?? ''));
        $session = \Drupal::request()->getSession();
        $session->set('v91_reservation_name', ['name' => $name, 'expires' => time() + 300]);
        $form_state->setRedirect('vintage91_events.home', [], ['fragment' => 'reservas']);
        return;
      }
    }
    catch (\Throwable $error) {
      $this->messenger()->addWarning($this->t('Servicio de consulta no disponible. Continúa con el nombre manual.'));
    }
    $form_state->setRebuild();
  }

}
