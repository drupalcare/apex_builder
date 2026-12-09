<?php

declare(strict_types=1);

namespace Drupal\apex_builder_person\Hook;

use Drupal\apex_builder\Hook\ApexBuilderCtHooks;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Family templates, phone and social links, and style sheet of apex_person.
 *
 * The parent picks `node--apex-ct--<mode>` for every styled type. This type
 * lists other fields, so it adds a more specific suggestion
 * (`node--apex-ct--<mode>--apex-person`) after the parent's, and attaches its
 * own library on the node's render array so the CSS bubbles into Views rows.
 */
final class ApexBuilderPersonCtHooks {

  /**
   * The bundle this class serves.
   */
  private const BUNDLE = 'apex_person';

  /**
   * Host (without a leading `www.`) => platform name shown for a profile link.
   *
   * A host also matches as a suffix (`en.wikipedia.org` is `wikipedia.org`).
   * Platform names are brand names and are not translated.
   */
  private const PLATFORMS = [
    'linkedin.com' => 'LinkedIn',
    'github.com' => 'GitHub',
    'gitlab.com' => 'GitLab',
    'x.com' => 'X',
    'twitter.com' => 'X',
    'facebook.com' => 'Facebook',
    'instagram.com' => 'Instagram',
    'youtube.com' => 'YouTube',
    'youtu.be' => 'YouTube',
    'mastodon.social' => 'Mastodon',
    'bsky.app' => 'Bluesky',
    'threads.net' => 'Threads',
    'medium.com' => 'Medium',
    'drupal.org' => 'Drupal.org',
    'orcid.org' => 'ORCID',
  ];

  /**
   * Registers the four type templates (one theme hook implementation each).
   *
   * @return array<string, array<string, mixed>>
   *   Theme definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $definitions = [];
    foreach (ApexBuilderCtHooks::MODES as $mode) {
      $definitions['node__apex_ct__' . $mode . '__apex_person'] = ['base hook' => 'node'];
    }
    return $definitions;
  }

  /**
   * Adds the type suggestion after the parent's family suggestion.
   *
   * @param list<string> $suggestions
   *   The theme hook suggestions, by reference.
   * @param array<string, mixed> $variables
   *   The node's render variables.
   */
  #[Hook('theme_suggestions_node_alter', order: new OrderAfter(modules: ['apex_builder']))]
  public function nodeSuggestions(array &$suggestions, array $variables): void {
    $node = $variables['elements']['#node'] ?? NULL;
    $mode = $variables['elements']['#view_mode'] ?? '';
    if ($node instanceof NodeInterface && $node->bundle() === self::BUNDLE
      && in_array($mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $suggestions[] = 'node__apex_ct__' . $mode . '__apex_person';
    }
  }

  /**
   * Gives the full template a dialable `tel:` target for the phone string.
   *
   * The phone field is plain text, so the href is built from digits and a
   * leading plus only; anything else is dropped. Empty when nothing is left.
   *
   * @param array<string, mixed> $variables
   *   The node's template variables, by reference.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== self::BUNDLE
      || !$node->hasField('apex_person_phone')) {
      return;
    }
    $raw = (string) $node->get('apex_person_phone')->value;
    $dial = preg_replace('/(?!^\+)[^0-9]/', '', trim($raw)) ?? '';
    $variables['apex_person_tel'] = preg_match('/\d/', $dial) === 1 ? $dial : '';
    $variables['apex_person_social_links'] = $this->socialLinks($node);
  }

  /**
   * Builds the profile links (label, URL, attributes), each labeled with its platform name.
   *
   * The label is the editor's link title when there is one, else the platform
   * derived from the URL host, else the host itself. The URL is never the
   * label. A value that is not a valid URI is skipped.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The person node.
   *
   * @return list<array<string, mixed>>
   *   One entry per link: label, url (URL) and attributes. The
   *   full template prints each with link() and adds the new-tab cue.
   */
  private function socialLinks(NodeInterface $node): array {
    if (!$node->hasField('apex_person_social')) {
      return [];
    }
    $links = [];
    foreach ($node->get('apex_person_social') as $item) {
      $uri = trim((string) $item->get('uri')->getValue());
      if ($uri === '') {
        continue;
      }
      try {
        $url = Url::fromUri($uri);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
      $title = trim((string) $item->get('title')->getValue());
      $links[] = [
        'label' => $title !== '' ? $title : self::platformLabel($uri),
        'url' => $url,
        'attributes' => ['rel' => 'me noopener', 'target' => '_blank'],
      ];
    }
    return $links;
  }

  /**
   * Names the platform a profile URL points at.
   *
   * @param string $uri
   *   The stored link URI.
   *
   * @return string
   *   The platform name, else the host without `www.`, else the URI.
   */
  public static function platformLabel(string $uri): string {
    $host = parse_url($uri, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
      return $uri;
    }
    $host = strtolower($host);
    if (str_starts_with($host, 'www.')) {
      $host = substr($host, 4);
    }
    foreach (self::PLATFORMS as $domain => $name) {
      if (!is_string($domain)) {
        continue;
      }
      if ($host === $domain || str_ends_with($host, '.' . $domain)) {
        return $name;
      }
    }
    return $host;
  }

  /**
   * Attaches the type library to the node.
   *
   * @param array<string, mixed> $build
   *   The node's render array, by reference.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The display being used.
   * @param string $view_mode
   *   The view mode.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($entity instanceof NodeInterface && $entity->bundle() === self::BUNDLE
      && in_array($view_mode, ApexBuilderCtHooks::MODES, TRUE)) {
      $build['#attached']['library'][] = 'apex_builder_person/ct';
    }
  }

}
