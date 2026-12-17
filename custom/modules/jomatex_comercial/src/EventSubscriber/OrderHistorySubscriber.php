<?php
namespace Drupal\jomatex_comercial\EventSubscriber;
use Drupal\state_machine\Event\WorkflowTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Historial privado en la actividad del pedido. No envia mensajes ni pagos. */
final class OrderHistorySubscriber implements EventSubscriberInterface {
  public static function getSubscribedEvents(): array {
    return ['commerce_order.post_transition' => 'record'];
  }
  public function record(WorkflowTransitionEvent $event): void {
    if ($event->getWorkflow()->getId() !== 'jomatex_pedidos') return;
    \Drupal::entityTypeManager()->getStorage('commerce_log')->generate($event->getEntity(), 'jomatex_transition', [
      'from_label' => (string) $event->getFromState()->getLabel(),
      'to_label' => (string) $event->getToState()->getLabel(),
    ])->save();
  }
}
