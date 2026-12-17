<?php

namespace Drupal\jomatex_cotizaciones\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Url;
use Drupal\jomatex_cotizaciones\QuoteCatalog;

/**
 * Lista privada de solicitudes, protegida por permiso administrativo.
 */
final class QuoteAdminController extends ControllerBase {

  public function listing(): array {
    $rows = [];
    $query = \Drupal::database()->select('jomatex_quote', 'q')->fields('q', ['id', 'created', 'full_name', 'email', 'product_title', 'sku', 'quantity', 'status'])->orderBy('id', 'DESC')->extend(PagerSelectExtender::class)->limit(30);
    $cell = static fn($text) => ['data' => ['#plain_text' => (string) $text]];
    $statuses = QuoteCatalog::statuses();
    foreach ($query->execute()->fetchAll() as $item) {
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => QuoteCatalog::code((int) $item->id), '#url' => Url::fromRoute('jomatex_cotizaciones.review', ['quote_id' => $item->id])]],
        $cell(\Drupal::service('date.formatter')->format((int) $item->created, 'custom', 'd/m/Y H:i', 'America/Lima')),
        $cell($item->full_name), $cell($item->email), $cell($item->product_title . ' / ' . $item->sku),
        $cell($item->quantity), $cell($statuses[$item->status] ?? $item->status),
      ];
    }
    return [
      'intro' => ['#plain_text' => 'Solicitudes recibidas. Revisa los datos antes de confirmar una cotización al cliente.'],
      'table' => ['#type' => 'table', '#header' => ['Código', 'Fecha (Perú)', 'Contacto', 'Correo', 'Producto / SKU', 'Cantidad', 'Estado'], '#rows' => $rows, '#empty' => 'Todavía no hay solicitudes registradas.'],
      'pager' => ['#type' => 'pager'],
      '#cache' => ['max-age' => 0],
    ];
  }

}

