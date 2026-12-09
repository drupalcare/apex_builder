<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Helper;

/**
 * The pure rules for switching share on for the content types (D7, D8).
 *
 * The module apex_share keeps its choices in the default theme's settings: the
 * content types that show the bar (`share__content_types_list`), the platforms
 * that appear in it (`share__platforms_list`, empty out of the box, which
 * renders no bar at all) and the copy-link button (`share__copy_link_on`).
 * This class decides which of those keys change for a given state and a given
 * set of bundles. It touches no service and writes nothing, so it is unit
 * tested; ShareEnabler reads and writes the settings around it.
 *
 * Additive only: a bundle is added, never removed; the platforms are set only
 * when the site has chosen none; a copy-link choice the site has made is kept.
 */
final class ShareDefaults {

  /**
   * The bundles that share (D7), as the display specs name them.
   *
   * Person does not share. Each type module enables its own bundle in
   * hook_install; this list is what enableInstalled() looks for when
   * apex_share is installed after them.
   */
  public const SHARING_BUNDLES = [
    'apex_article',
    'apex_announcement',
    'apex_case_study',
    'apex_event',
    'apex_faq',
    'apex_location',
    'apex_page',
    'apex_resource',
    'apex_service',
    'apex_testimonial',
  ];

  /**
   * The platforms switched on when the site has none (D8).
   *
   * Ids as apex_social's platform registry and apex_share's share_urls.yml
   * spell them: X is `twitter`.
   */
  public const PLATFORMS = ['linkedin', 'facebook', 'twitter', 'email'];

  /**
   * The theme setting keys this class reads and writes.
   */
  public const KEY_TYPES = 'share__content_types_list';

  public const KEY_PLATFORMS = 'share__platforms_list';

  public const KEY_COPY_LINK = 'share__copy_link_on';

  /**
   * The settings that change when these bundles are enabled for share.
   *
   * @param array<string, mixed> $current
   *   The default theme's effective values for the three keys; a key that is
   *   not set is absent or NULL.
   * @param list<string> $bundles
   *   The bundles to enable.
   *
   * @return array<string, mixed>
   *   Only the keys whose value changes, setting key => new value. Empty when
   *   nothing needs to change.
   */
  public static function changes(array $current, array $bundles): array {
    $bundles = array_values(array_unique(array_filter($bundles, 'is_string')));
    if ($bundles === []) {
      return [];
    }
    $changes = [];

    $types = self::strings($current[self::KEY_TYPES] ?? NULL);
    $merged = array_values(array_unique(array_merge($types, $bundles)));
    if ($merged !== $types) {
      $changes[self::KEY_TYPES] = $merged;
    }

    // A bundle alone renders nothing while the platform list is empty (D8).
    if (self::strings($current[self::KEY_PLATFORMS] ?? NULL) === []) {
      $changes[self::KEY_PLATFORMS] = self::PLATFORMS;
      // Unset means the module default, which is on; write it so the choice is
      // visible in the settings form. An explicit FALSE is the site's choice.
      if (($current[self::KEY_COPY_LINK] ?? NULL) === NULL) {
        $changes[self::KEY_COPY_LINK] = TRUE;
      }
    }
    return $changes;
  }

  /**
   * The string items of a settings value, in order; anything else is empty.
   *
   * @return list<string>
   *   The strings.
   */
  private static function strings(mixed $value): array {
    return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
  }

}
