<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Plugin\Mail;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\MailFormatHelper;
use Drupal\Core\Mail\Plugin\Mail\SymfonyMailer;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Sends every email in the design of the site, with a plain text copy.
 *
 * Emails are written as plain text, for example under Configuration, Account
 * settings. Three things get a look of their own:
 * - a line that starts with "# " is the heading,
 * - a paragraph such as "Set a new password: https://..." is a button,
 * - everything after a line with "---" is the small print.
 */
#[Mail(
  id: 'impeccabyte_html',
  label: new TranslatableMarkup('Impeccabyte design'),
)]
final class HtmlMail extends SymfonyMailer {

  /**
   * The designed version of the email that is going out.
   */
  private string $html = '';

  public function __construct(
    LoggerInterface $logger,
    private readonly RendererInterface $renderer,
    private readonly ThemeExtensionList $themes,
  ) {
    parent::__construct($logger);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $container->get('logger.channel.mail'),
      $container->get('renderer'),
      $container->get('extension.list.theme'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function format(array $message): array {
    $lines = [];
    foreach ($message['body'] as $part) {
      $lines[] = $part instanceof MarkupInterface ? MailFormatHelper::htmlToText($part) : (string) $part;
    }
    $text = trim(str_replace("\r\n", "\n", implode("\n\n", $lines)));
    $message['html'] = $this->design((string) $message['subject'], $text);
    $message['body'] = MailFormatHelper::wrapMail(preg_replace(['/^# /m', '/^---$/m'], ['', '-- '], $text));
    return $message;
  }

  /**
   * {@inheritdoc}
   */
  public function mail(array $message): bool {
    $this->html = (string) ($message['html'] ?? '');
    return parent::mail($message);
  }

  /**
   * {@inheritdoc}
   */
  protected function getMailer(): MailerInterface {
    return new class(parent::getMailer(), $this->html) implements MailerInterface {

      public function __construct(
        private readonly MailerInterface $mailer,
        private readonly string $html,
      ) {}

      /**
       * {@inheritdoc}
       */
      public function send(RawMessage $message, ?Envelope $envelope = NULL): void {
        if ($message instanceof Email && $this->html !== '') {
          $message->html($this->html);
        }
        $this->mailer->send($message, $envelope);
      }

    };
  }

  /**
   * Turns the text into the parts of the design.
   */
  private function design(string $subject, string $text): string {
    [$main, $note] = array_pad(preg_split('/^---$/m', $text, 2), 2, '');
    $parts = [];
    foreach ($this->paragraphs($main) as $paragraph) {
      if (str_starts_with($paragraph, '# ')) {
        $parts[] = ['kind' => 'heading', 'text' => substr($paragraph, 2)];
      }
      elseif (preg_match('~^([^\n]{1,60}): (https?://\S+)$~', $paragraph, $match)) {
        $parts[] = ['kind' => 'button', 'text' => $match[1], 'url' => $match[2]];
      }
      else {
        $parts[] = ['kind' => 'text', 'text' => $paragraph];
      }
    }
    $home = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    $build = [
      '#theme' => 'impeccabyte_email',
      '#subject' => $subject,
      '#parts' => $parts,
      '#note' => $this->paragraphs($note),
      '#address' => \Drupal::config('impeccabyte_site.wording')->get('mail_address'),
      '#home' => $home,
      '#logo' => Url::fromUri('base:' . $this->themes->getPath('impeccabyte') . '/email-logo.png', ['absolute' => TRUE])->toString(),
    ];
    return (string) $this->renderer->renderInIsolation($build);
  }

  /**
   * Splits a text at its empty lines.
   */
  private function paragraphs(string $text): array {
    return array_values(array_filter(array_map(trim(...), preg_split('/\n\s*\n/', $text)), strlen(...)));
  }

}
