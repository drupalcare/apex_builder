<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Helper;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Switches apex_share on for the content types, in the default theme (D7, D8).
 *
 * A type module calls enableFor() from its hook_install; apex_builder calls
 * enableInstalled() when apex_share arrives after the types. Both do nothing
 * while apex_share is absent (its settings do not exist yet) and write only the
 * keys ShareDefaults::changes() returns, into `<default theme>.settings`.
 */
final class ShareEnabler {

  /**
   * Constructs the enabler.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeSettingsProvider $themeSettings,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Enables share for the given bundles.
   *
   * @param list<string> $bundles
   *   Bundle machine names, for example `apex_article`.
   *
   * @return bool
   *   TRUE when a setting was written.
   */
  public function enableFor(array $bundles): bool {
    if (!$this->moduleHandler->moduleExists('apex_share')) {
      return FALSE;
    }
    $theme = $this->configFactory->get('system.theme')->get('default');
    if (!is_string($theme) || $theme === '') {
      return FALSE;
    }
    $current = [];
    foreach ([ShareDefaults::KEY_TYPES, ShareDefaults::KEY_PLATFORMS, ShareDefaults::KEY_COPY_LINK] as $key) {
      $current[$key] = $this->themeSettings->getSetting($key, $theme);
    }
    $changes = ShareDefaults::changes($current, $bundles);
    if ($changes === []) {
      return FALSE;
    }
    $config = $this->configFactory->getEditable($theme . '.settings');
    foreach ($changes as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $value);
    }
    $config->save();
    return TRUE;
  }

  /**
   * Enables share for every sharing content type that exists on the site.
   *
   * @return bool
   *   TRUE when a setting was written.
   */
  public function enableInstalled(): bool {
    $installed = array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple(ShareDefaults::SHARING_BUNDLES));
    return $this->enableFor(array_map('strval', $installed));
  }

}
