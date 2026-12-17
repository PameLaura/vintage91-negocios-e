<?php

namespace Drupal\vintage91_events;

use Drupal\commerce_checkout\Entity\CheckoutFlow;
use Drupal\commerce_order\Entity\OrderType;
use Drupal\commerce_product\Entity\ProductVariationType;
use Drupal\commerce_shipping\Entity\ShippingMethod;

final class Shipping {

  public static function configure(): void {
    $variationType = ProductVariationType::load('default');
    $variationType->set('traits', array_values(array_unique([...$variationType->get('traits'), 'purchasable_entity_shippable'])))->save();
    $orderType = OrderType::load('default');
    $orderType->setThirdPartySetting('commerce_shipping', 'shipment_type', 'default')->set('workflow', 'v91_order')->save();
    $flow = CheckoutFlow::load('default');
    $configuration = $flow->get('configuration');
    $configuration['panes']['shipping_information'] = [
      'step' => 'order_information', 'weight' => 2, 'require_shipping_profile' => TRUE, 'auto_recalculate' => TRUE,
    ];
    $configuration['panes']['payment_information'] = ['step' => 'order_information', 'weight' => 3];
    $configuration['panes']['payment_process'] = ['step' => 'payment', 'weight' => 0];
    $configuration['panes']['billing_information']['step'] = '_disabled';
    $flow->set('configuration', $configuration)->save();

    $minimum = [
      'target_plugin_id' => 'order_total_price',
      'target_plugin_configuration' => [
        'operator' => '>=', 'type' => 'subtotal',
        'amount' => ['number' => '25.00', 'currency_code' => 'PEN'],
      ],
    ];
    $rates = [
      ['Delivery · Centro', '3.00', '25–35 min', [$minimum]],
      ['Delivery · Norte', '5.00', '35–45 min', [$minimum]],
      ['Delivery · Sur', '5.00', '35–45 min', [$minimum]],
      ['Recoger · Centro', '0.00', '', []],
      ['Recoger · Avenida', '0.00', '', []],
      ['Recoger · Terminal', '0.00', '', []],
    ];
    foreach ($rates as $weight => [$name, $amount, $time, $conditions]) {
      ShippingMethod::create([
        'name' => $name,
        'plugin' => [
          'target_plugin_id' => 'flat_rate',
          'target_plugin_configuration' => [
            'rate_label' => $name, 'rate_description' => $time,
            'rate_amount' => ['number' => $amount, 'currency_code' => 'PEN'],
            'services' => ['default'], 'workflow' => 'shipment_default',
          ],
        ],
        'conditions' => $conditions, 'weight' => $weight, 'status' => TRUE,
      ])->save();
    }
  }

}

