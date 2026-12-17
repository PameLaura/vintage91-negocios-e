<?php

namespace Drupal\vintage91_notifications;

use Drupal\webform\WebformSubmissionInterface;

final class ReservationNotices {

  public static function isConfirmed(WebformSubmissionInterface $submission): bool {
    return $submission->getWebform()?->id() === 'v91_table'
      && !$submission->isDraft()
      && ($submission->getData()['estado'] ?? '') === 'confirmed';
  }

  public static function enqueue(WebformSubmissionInterface $submission): void {
    $queue = \Drupal::queue('v91_reservation_notices');
    foreach (['customer_email', 'owner_email', 'customer_whatsapp', 'owner_whatsapp'] as $target) {
      $queue->createItem([
        'sid' => (int) $submission->id(),
        'target' => $target,
        'created' => time(),
      ]);
    }
  }

  public static function details(WebformSubmissionInterface $submission): array {
    $data = $submission->getData();
    $sede = (string) ($data['sede'] ?? '');
    if (ctype_digit($sede)) {
      $node = \Drupal::entityTypeManager()->getStorage('node')->load($sede);
      if ($node) {
        $sede = $node->label();
      }
    }
    $elements = $submission->getWebform()->getElementsDecodedAndFlattened();
    $occasion = (string) ($data['ocasion'] ?? '');
    $occasion = $elements['ocasion']['#options'][$occasion] ?? $occasion;
    $date = (string) ($data['fecha'] ?? '');
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return [
      'fecha' => $parsed ? $parsed->format('d/m/Y') : $date,
      'hora' => (string) ($data['hora'] ?? ''),
      'personas' => (string) ($data['personas'] ?? ''),
      'sede' => $sede,
      'ocasion' => (string) $occasion,
    ];
  }

  public static function setting(string $name): string {
    return trim((string) getenv($name));
  }

}
