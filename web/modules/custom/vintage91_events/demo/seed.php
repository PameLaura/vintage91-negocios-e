<?php

use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_store\Entity\Store;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;

$manager = \Drupal::entityTypeManager();
if ($manager->getStorage('commerce_product')->getQuery()->accessCheck(FALSE)->count()->execute()) {
  throw new RuntimeException('El contenido de muestra requiere un catálogo vacío.');
}
$store = Store::create([
  'type' => 'online', 'name' => 'Vintage 91', 'mail' => \Drupal::config('system.site')->get('mail'),
  'default_currency' => 'PEN', 'address' => ['country_code' => 'PE', 'locality' => 'Lima'],
  'is_default' => TRUE,
]);
$store->save();
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree('v91_category');
$menu = [
  [
    ['Lomo Saltado 91', 'Salteado al wok con papas y arroz.', ['Lomo de res', 'Cebolla', 'Tomate', 'Papas', 'Arroz'], 'Casa', [['Personal', '1 persona · 350 g', 32], ['Para compartir', '2 personas · 650 g', 58], ['Familiar', '4 personas · 1.3 kg', 110]]],
    ['Trucha Frita', 'Trucha dorada servida con guarnición.', ['Trucha', 'Limón'], '', [['Mediana', '300 g', 28], ['Grande', '450 g', 38]]],
    ['Hamburguesa Retro', 'Hamburguesa de la casa con papas.', ['Carne de res', 'Pan', 'Papas'], '', [['Simple', 'Una carne', 24], ['Doble', 'Dos carnes', 32], ['Doble XL', 'Dos carnes y papas grandes', 38]]],
    ['Alitas BBQ', 'Alitas bañadas en salsa BBQ.', ['Pollo', 'Salsa BBQ'], '', [['6 unidades', 'Porción pequeña', 17], ['8 unidades', 'Porción mediana', 22], ['14 unidades', 'Para compartir', 36]]],
  ],
  [
    ['Pisco Sour', 'Clásico peruano con limón y espuma.', ['Pisco', 'Limón', 'Jarabe', 'Clara de huevo'], 'Favorito', [['Copa', '200 ml', 20], ['Jarra', '750 ml', 55]]],
    ['Old Fashioned', 'Whisky, amargo y notas de naranja.', ['Whisky', 'Amargo', 'Naranja'], '', [['Simple', 'Una medida', 26], ['Doble', 'Dos medidas', 38]]],
    ['Chilcano', 'Pisco y ginger ale con limón.', ['Pisco', 'Ginger ale', 'Limón'], '', [['Vaso', '350 ml', 18], ['Jarra', '1 L', 50]]],
  ],
  [],
  [
    ['Suspiro Limeño', 'Manjar suave con merengue.', ['Leche', 'Huevo', 'Azúcar'], '', [['Individual', 'Una porción', 12], ['Para compartir', 'Dos porciones', 22]]],
    ['Flan de la Abuela', 'Flan casero con caramelo.', ['Leche', 'Huevo', 'Caramelo'], '', [['Individual', 'Una porción', 10], ['Para compartir', 'Dos porciones', 18]]],
  ],
];
foreach (['Rubia' => [15, 28, 75], 'Roja' => [16, 29, 78], 'Negra' => [16, 30, 80]] as $name => [$bottle, $jug, $tower]) {
  $menu[2][] = ["Artesanal $name", 'Cerveza artesanal servida fría.', ['Malta', 'Lúpulo'], '', [['Botella', '500 ml', $bottle], ['Jarra', '1 L', $jug], ['Torre', '3 L', $tower]]];
}
$index = 0;
foreach ($menu as $category => $items) {
  foreach ($items as [$name, $summary, $ingredients, $badge, $portions]) {
    $variations = [];
    ++$index;
    foreach ($portions as $i => [$portion, $detail, $amount]) {
      $variations[] = ProductVariation::create([
        'type' => 'default', 'title' => $portion, 'sku' => sprintf('V91-%02d-%02d', $index, $i + 1),
        'price' => new Price((string) $amount, 'PEN'), 'field_v91_detail' => $detail, 'status' => TRUE,
      ]);
    }
    Product::create([
      'type' => 'default', 'title' => $name, 'stores' => [$store], 'variations' => $variations,
      'status' => TRUE, 'field_v91_category' => $terms[$category]->tid, 'field_v91_short' => $summary,
      'field_v91_long' => "$summary Consulta las presentaciones para elegir tu porción.",
      'field_v91_ingredients' => $ingredients, 'field_v91_badge' => $badge ?: NULL,
    ])->save();
  }
}
$venues = [];
foreach (['Centro', 'Avenida', 'Terminal'] as $name) {
  $venue = Node::create([
    'type' => 'v91_venue', 'title' => "Vintage 91 · $name", 'status' => 1,
    'field_v91_address' => 'Dirección de ejemplo · actualizar antes de publicar',
    'field_v91_schedule' => 'Martes a domingo · 12:00–00:00',
  ]);
  $venue->save();
  $venues[] = $venue;
}
$events = [
  ['Noche de Vinilos', '2026-11-13 21:00', 'musica', 0, 60, 23, 'Discos de los setenta y ochenta.'],
  ['Jazz en Vivo', '2026-11-21 20:30', 'musica', 15, 40, 12, 'Cuarteto en vivo y coctelería clásica.'],
  ['Karaoke Retro', '2026-11-27 21:00', 'show', 0, 50, 31, 'Una noche para cantar tus clásicos favoritos.'],
  ['Noche de Boleros', '2026-12-05 20:00', 'cena', 65, 30, 6, 'Trovadores en vivo y cena especial.'],
];
foreach ($events as $i => [$name, $date, $type, $price, $capacity, $available, $summary]) {
  $local = new DateTimeImmutable($date, new DateTimeZone('America/Lima'));
  $program = [];
  foreach ([[$local->modify('-30 minutes'), 'Recepción'], [$local, $name]] as [$time, $activity]) {
    $paragraph = Paragraph::create(['type' => 'v91_program', 'field_v91_time' => $time->format('H:i'), 'field_v91_activity' => $activity]);
    $program[] = ['entity' => $paragraph];
  }
  Node::create([
    'type' => 'v91_event', 'title' => $name, 'status' => 1,
    'field_v91_datetime' => $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s'),
    'field_v91_kind' => $type, 'field_v91_price' => $price,
    'field_v91_capacity' => $capacity, 'field_v91_available' => $available,
    'field_v91_short' => $summary, 'field_v91_long' => $summary,
    'field_v91_venue' => $venues[$i % 3]->id(), 'field_v91_program' => $program,
  ])->save();
}
echo "$index productos, " . count($events) . " eventos y " . count($venues) . " sedes de ejemplo.\n";

