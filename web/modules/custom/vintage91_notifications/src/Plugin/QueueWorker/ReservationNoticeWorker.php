<?php

namespace Drupal\vintage91_notifications\Plugin\QueueWorker;

use Drupal\Core\Annotation\Translation;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\DelayedRequeueException;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\vintage91_notifications\ReservationNotices;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;

#[QueueWorker(
  id: 'v91_reservation_notices',
  title: new TranslatableMarkup('VINTAGE 91 reservation notices'),
  cron: ['time' => 30],
)]
final class ReservationNoticeWorker extends QueueWorkerBase {

  public function processItem($data): void {
    $sid = (int) ($data['sid'] ?? 0);
    $target = (string) ($data['target'] ?? '');
    $created = (int) ($data['created'] ?? 0);
    if (!$sid || !in_array($target, ['customer_email', 'owner_email', 'customer_whatsapp', 'owner_whatsapp'], TRUE)) {
      return;
    }
    if ($created < time() - 86400) {
      \Drupal::logger('v91_notices')->warning('Expired notice for reservation @id, channel @target.', ['@id' => $sid, '@target' => $target]);
      return;
    }
    $submission = \Drupal::entityTypeManager()->getStorage('webform_submission')->load($sid);
    if (!$submission || !ReservationNotices::isConfirmed($submission)) {
      return;
    }
    $values = $submission->getData();
    $details = ReservationNotices::details($submission);
    $owner = str_starts_with($target, 'owner_');
    $whatsapp = str_ends_with($target, '_whatsapp');
    if ($whatsapp && !$owner && empty($values['whatsapp_avisos'])) {
      return;
    }
    $recipient = $owner
      ? ReservationNotices::setting($whatsapp ? 'V91_OWNER_WHATSAPP' : 'V91_OWNER_EMAIL')
      : trim((string) ($values[$whatsapp ? 'telefono' : 'email'] ?? ''));
    if (!$recipient && !$owner) {
      return;
    }
    try {
      if ($whatsapp) {
        $this->sendWhatsApp($recipient, $owner, $details);
      }
      else {
        $this->sendEmail($recipient, $owner, $details);
      }
    }
    catch (\Throwable $e) {
      // Never log credentials, contact details or provider response bodies.
      throw new DelayedRequeueException(300, 'Reservation notice delivery is not ready.');
    }
  }

  private function sendEmail(string $recipient, bool $owner, array $details): void {
    $dsn = ReservationNotices::setting('V91_MAILER_DSN');
    $from = ReservationNotices::setting('V91_MAIL_FROM');
    if (!$dsn || !filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
      throw new \RuntimeException('Email configuration incomplete.');
    }
    $text = ($owner ? 'Una reserva ha sido confirmada.' : 'Su reserva ha sido confirmada.')
      . "\nFecha: {$details['fecha']}\nHora: {$details['hora']}\nPersonas: {$details['personas']}"
      . "\nSede: {$details['sede']}\nOcasión: {$details['ocasion']}";
    if ($owner) {
      $host = getenv('SITE_HOST');
      if ($host) {
        $text .= "\nResultados: https://" . $host . "/admin/structure/webform/manage/v91_table/results/submissions";
      }
    }
    $email = (new Email())->from($from)->to($recipient)
      ->subject('VINTAGE 91 - Reserva confirmada')->text($text);
    (new Mailer(Transport::fromDsn($dsn)))->send($email);
  }

  private function sendWhatsApp(string $recipient, bool $owner, array $details): void {
    $token = ReservationNotices::setting('V91_WA_TOKEN');
    $phoneId = ReservationNotices::setting('V91_WA_PHONE_ID');
    $template = ReservationNotices::setting($owner ? 'V91_WA_OWNER_TEMPLATE' : 'V91_WA_CUSTOMER_TEMPLATE');
    $version = ReservationNotices::setting('V91_WA_API_VERSION') ?: 'v27.0';
    $language = ReservationNotices::setting('V91_WA_LANGUAGE') ?: 'es';
    $number = preg_replace('/\D+/', '', $recipient);
    $country = ReservationNotices::setting('V91_WA_DEFAULT_COUNTRY');
    if ($country && strlen($number) === 9 && ctype_digit($country)) {
      $number = $country . $number;
    }
    if (!$token || !ctype_digit($phoneId) || !$template ||
        !preg_match('/^v[0-9]+\.[0-9]+$/', $version) || !preg_match('/^[1-9][0-9]{7,14}$/', $number)) {
      throw new \RuntimeException('WhatsApp configuration incomplete.');
    }
    $parameters = [];
    foreach (['fecha', 'hora', 'personas', 'sede', 'ocasion'] as $key) {
      $parameters[] = ['type' => 'text', 'text' => $details[$key] !== '' ? $details[$key] : '-'];
    }
    \Drupal::httpClient()->post("https://graph.facebook.com/$version/$phoneId/messages", [
      'headers' => ['Authorization' => 'Bearer ' . $token],
      'json' => [
        'messaging_product' => 'whatsapp',
        'to' => $number,
        'type' => 'template',
        'template' => [
          'name' => $template,
          'language' => ['code' => $language],
          'components' => [['type' => 'body', 'parameters' => $parameters]],
        ],
      ],
      'timeout' => 10,
    ]);
  }

}
