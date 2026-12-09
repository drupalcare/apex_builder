<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\Service\Media\PlaceholderMediaProvider;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the placeholder provider rotates and reuses (never re-creates) media.
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class PlaceholderMediaProviderTest extends KernelTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['system', 'user', 'field', 'image', 'file', 'media'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media']);

    $this->createMediaType('image', ['id' => 'test_image']);
  }

  /**
   * Builds the provider, reading the shipped placeholder images.
   *
   * @return \Drupal\apex_builder_compose\Service\Media\PlaceholderMediaProvider
   *   The provider under test.
   */
  private function provider(): PlaceholderMediaProvider {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn(dirname(__DIR__, 3));

    return new PlaceholderMediaProvider(
      $this->container->get('entity_type.manager'),
      $this->container->get('file.repository'),
      $this->container->get('file_system'),
      $resolver,
    );
  }

  /**
   * Counts placeholder media entities.
   *
   * @return int
   *   The count.
   */
  private function mediaCount(): int {
    return count($this->container->get('entity_type.manager')
      ->getStorage('media')->loadByProperties(['bundle' => 'test_image']));
  }

  /**
   * Slots rotate over four placeholders, created once and reused.
   */
  public function testRotatesAndReuses(): void {
    $provider = $this->provider();

    $ids = [];
    for ($i = 0; $i <= 4; $i++) {
      $ids[$i] = $provider->placeholder('test_image', $i);
    }

    // Four placeholders are created.
    $this->assertSame(4, $this->mediaCount());
    // The first four slots are distinct; the fifth wraps to the first.
    $this->assertCount(4, array_unique([$ids[0], $ids[1], $ids[2], $ids[3]]));
    $this->assertSame($ids[0], $ids[4]);

    // A fresh provider reuses the existing media, creating none.
    $reuse = $this->provider()->placeholder('test_image', 0);
    $this->assertSame($ids[0], $reuse);
    $this->assertSame(4, $this->mediaCount());
  }

  /**
   * An unknown media type yields no placeholder, and never throws.
   */
  public function testUnknownMediaTypeReturnsNull(): void {
    $this->assertNull($this->provider()->placeholder('no_such_type', 0));
  }

}
