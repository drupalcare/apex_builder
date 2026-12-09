<?php

declare(strict_types=1);

namespace Drupal\apex_builder\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\taxonomy\Plugin\views\filter\TaxonomyIndexTid;
use Drupal\views\Plugin\views\filter\Bundle;
use Drupal\views\ViewExecutable;

/**
 * Offers only the categories a listing can actually show.
 *
 * Every content type shares one vocabulary, `apex_tx_category`, so the
 * exposed "Category" select of a listing (`taxonomy_index_tid`, `limit: true`)
 * offers every term of it, including terms only other types use. A visitor
 * picking one of those gets "no results". Core's filter has no "only used
 * terms" setting, and its `reduce` option keeps a fixed list in stored config,
 * which would go stale as content changes. So the options are trimmed here,
 * when the form is built, to the terms that published nodes of the listing's
 * bundles reference.
 *
 * A listing is found by its filters, not its id: an exposed
 * `taxonomy_index_tid` filter on `apex_tx_category` plus a node `bundle`
 * filter. A view with no bundle filter is left alone, since every term could
 * match it. The option a visitor already asked for (an old link) is kept, so
 * the form does not refuse it as an invalid choice.
 */
final class ApexBuilderCategoryFilterHooks {

  /**
   * The vocabulary every content type shares.
   */
  private const VOCABULARY = 'apex_tx_category';

  /**
   * The field that references it on every bundle that carries it.
   */
  private const FIELD = 'apex_category';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, for the node aggregate query and list tags.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Trims each shared-category select to the terms the listing uses.
   *
   * @param array<string, mixed> $form
   *   The exposed form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state; carries the view.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function exposedFormAlter(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if (!$view instanceof ViewExecutable || $view->storage->get('base_table') !== 'node_field_data') {
      return;
    }
    $bundles = $this->bundles($view);
    if ($bundles === []) {
      return;
    }

    $used = NULL;
    foreach ($view->filter as $handler) {
      if (!$handler instanceof TaxonomyIndexTid
        || empty($handler->options['exposed'])
        || ($handler->options['vid'] ?? NULL) !== self::VOCABULARY
        || ($handler->options['type'] ?? NULL) !== 'select') {
        continue;
      }
      $identifier = $handler->options['expose']['identifier'] ?? '';
      if (!isset($form[$identifier]['#options']) || !is_array($form[$identifier]['#options'])) {
        continue;
      }
      $used ??= $this->usedTermIds($bundles);
      $requested = (array) ($form_state->getUserInput()[$identifier] ?? []);
      foreach ($form[$identifier]['#options'] as $key => $label) {
        // 'All' is the "- Any -" choice; hierarchy options are objects whose
        // key is not a term id, so they are left as they are.
        if ($key === 'All' || is_object($label)) {
          continue;
        }
        if (!isset($used[(string) $key]) && !in_array((string) $key, $requested, TRUE)) {
          unset($form[$identifier]['#options'][$key]);
        }
      }
    }

    if ($used !== NULL) {
      $node_type = $this->entityTypeManager->getDefinition('node');
      $cacheability = (new CacheableMetadata())
        ->addCacheContexts(['user.node_grants:view'])
        ->addCacheTags($node_type->getListCacheTags());
      foreach ($bundles as $bundle) {
        $cacheability->addCacheTags($node_type->getBundleListCacheTags($bundle));
      }
      $cacheability->merge(CacheableMetadata::createFromRenderArray($form))->applyTo($form);
    }
  }

  /**
   * Returns the node bundles a view is limited to.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view.
   *
   * @return list<string>
   *   Bundle machine names, or an empty list when the view does not limit them.
   */
  private function bundles(ViewExecutable $view): array {
    foreach ($view->filter as $handler) {
      if ($handler instanceof Bundle
        && empty($handler->options['exposed'])
        && ($handler->options['operator'] ?? 'in') === 'in'
        && is_array($handler->options['value'] ?? NULL)) {
        return array_values(array_map('strval', array_filter($handler->options['value'])));
      }
    }
    return [];
  }

  /**
   * Returns the category term ids published nodes of the bundles reference.
   *
   * Access-checked, so a term only an unpublished or hidden node carries is not
   * offered to a visitor who could not see that node.
   *
   * @param list<string> $bundles
   *   Node bundle machine names.
   *
   * @return array<string, true>
   *   Term ids as keys.
   */
  private function usedTermIds(array $bundles): array {
    $rows = $this->entityTypeManager->getStorage('node')
      ->getAggregateQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundles, 'IN')
      ->condition('status', 1)
      ->exists(self::FIELD)
      ->groupBy(self::FIELD)
      ->execute();
    $used = [];
    foreach ($rows as $row) {
      $tid = $row[self::FIELD . '_target_id'] ?? NULL;
      if ($tid !== NULL) {
        $used[(string) $tid] = TRUE;
      }
    }
    return $used;
  }

}
