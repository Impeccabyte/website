<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Shows "The power's out" when something breaks.
 *
 * The page is a plain file, so it works when Drupal does not. Sites that show
 * errors on screen, such as a developer's copy, still get the error itself.
 */
final class ErrorPageSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After the error is logged, and before Drupal's own plain answer.
    return [KernelEvents::EXCEPTION => ['onException', -240]];
  }

  /**
   * Answers with the page.
   */
  public function onException(ExceptionEvent $event): void {
    $exception = $event->getThrowable();
    if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() !== 500) {
      return;
    }
    $format = $event->getRequest()->getRequestFormat();
    $file = DRUPAL_ROOT . '/500.html';
    if ($format !== 'html' || $event->getRequest()->isXmlHttpRequest() || !is_file($file)) {
      return;
    }
    try {
      if ($this->configFactory->get('system.logging')->get('error_level') !== 'hide') {
        return;
      }
    }
    catch (\Throwable) {
      // Without a database we cannot ask. Visitors come first.
    }
    $event->setResponse(new Response((string) file_get_contents($file), 500, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']));
  }

}
