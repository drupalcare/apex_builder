<?php

declare(strict_types=1);

namespace Drupal\apex_builder_ai_test;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;

/**
 * Swaps the real AI gateway for the deterministic stub during tests.
 */
final class ApexBuilderAiTestServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('apex_builder_ai.gateway')) {
      $container->getDefinition('apex_builder_ai.gateway')
        ->setClass(StubAiGateway::class)
        ->setArguments([]);
    }
  }

}
