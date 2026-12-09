<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Availability;

use Drupal\apex_builder_compose\Model\ModuleAvailability;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Renders the "what you can build" availability panel.
 */
final class AvailabilityPanelBuilder implements AvailabilityPanelBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs an AvailabilityPanelBuilder.
   *
   * @param \Drupal\apex_builder_compose\Service\Availability\AvailabilityProviderInterface $provider
   *   Supplies the discovered modules and their enabled status.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly AvailabilityProviderInterface $provider,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#type' => 'details',
      '#title' => $this->t('🧩 What you can build'),
      '#open' => FALSE,
      '#weight' => 20,
      '#attributes' => ['class' => ['apex-builder-compose__availability']],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['apex-builder-compose__avail-intro']],
        'text' => [
          '#plain_text' => $this->t('Compose builds with the modules you have enabled. Enable more to unlock them here.'),
        ],
      ],
      'bundles' => $this->group(
        $this->t('Section types (paragraph bundles)'),
        $this->provider->paragraphBundleModules(),
      ),
      'patterns' => $this->group(
        $this->t('Dynamic patterns (VVJ Views)'),
        $this->provider->vvjPatterns(),
      ),
    ];
  }

  /**
   * Builds one titled group of availability rows.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The group heading.
   * @param list<\Drupal\apex_builder_compose\Model\ModuleAvailability> $items
   *   The modules in the group.
   *
   * @return array<string, mixed>
   *   The group render array.
   */
  private function group(TranslatableMarkup $title, array $items): array {
    $group = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['apex-builder-compose__avail-group']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h4',
        '#attributes' => ['class' => ['apex-builder-compose__avail-heading']],
        'text' => ['#plain_text' => $title],
      ],
    ];

    if ($items === []) {
      $group['empty'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['apex-builder-compose__avail-empty']],
        'text' => ['#plain_text' => $this->t('None found on this site.')],
      ];

      return $group;
    }

    $list = [
      '#type' => 'html_tag',
      '#tag' => 'ul',
      '#attributes' => ['class' => ['apex-builder-compose__avail-list']],
    ];
    foreach ($items as $index => $item) {
      $list['item_' . $index] = $this->row($item);
    }
    $group['list'] = $list;

    return $group;
  }

  /**
   * Builds one module row: status (color + text), label, and hint.
   *
   * @param \Drupal\apex_builder_compose\Model\ModuleAvailability $item
   *   The module.
   *
   * @return array<string, mixed>
   *   The row render array.
   */
  private function row(ModuleAvailability $item): array {
    $state = $item->enabled ? 'enabled' : 'disabled';
    // The word carries the state; color only reinforces it (never color
    // alone), so it reads in forced-colors mode and for color-blind users.
    $statusText = $item->enabled ? $this->t('Enabled') : $this->t('Not enabled');

    $row = [
      '#type' => 'html_tag',
      '#tag' => 'li',
      '#attributes' => [
        'class' => [
          'apex-builder-compose__avail-item',
          'apex-builder-compose__avail-item--' . $state,
        ],
      ],
      'status' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => ['class' => ['apex-builder-compose__avail-status']],
        'text' => ['#plain_text' => $statusText],
      ],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => ['class' => ['apex-builder-compose__avail-label']],
        'text' => ['#plain_text' => $item->label],
      ],
    ];

    if ($item->description !== '') {
      $row['desc'] = [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => ['class' => ['apex-builder-compose__avail-desc']],
        'text' => ['#plain_text' => $item->description],
      ];
    }

    // A disabled module the editor must fetch links to its project page.
    if (!$item->enabled && $item->projectUrl !== NULL) {
      $row['install'] = [
        '#type' => 'html_tag',
        '#tag' => 'a',
        '#attributes' => [
          'href' => $item->projectUrl,
          'target' => '_blank',
          'rel' => 'noreferrer noopener',
          'class' => ['apex-builder-compose__avail-install'],
        ],
        'text' => ['#plain_text' => $this->t('Get it')],
      ];
    }

    return $row;
  }

}
