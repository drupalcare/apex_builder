<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Media;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\MediaTypeInterface;

/**
 * Creates and reuses a rotating set of placeholder image media entities.
 */
final class PlaceholderMediaProvider implements PlaceholderMediaProviderInterface {

  /**
   * How many placeholder images ship, and rotate across image slots.
   */
  private const COUNT = 4;

  /**
   * Where the created placeholder files live in the public file system.
   */
  private const DESTINATION = 'public://apex_builder_compose';

  /**
   * Resolved media ids per media type; keyed by bundle, NULL until resolved.
   *
   * @var array<string, list<int>>
   */
  private array $cache = [];

  /**
   * Constructs a PlaceholderMediaProvider.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads media types and creates media entities.
   * @param \Drupal\file\FileRepositoryInterface $fileRepository
   *   Writes the placeholder files as managed files.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   Prepares the destination directory.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates the shipped placeholder images.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileRepositoryInterface $fileRepository,
    private readonly FileSystemInterface $fileSystem,
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function placeholder(string $mediaBundle, int $index): ?int {
    $ids = $this->cache[$mediaBundle] ?? $this->ensure($mediaBundle);

    return $ids === [] ? NULL : $ids[$index % count($ids)];
  }

  /**
   * Loads or creates the placeholder media for one image media type.
   *
   * @param string $mediaBundle
   *   The media type machine name.
   *
   * @return list<int>
   *   The placeholder media ids; empty when they cannot be created.
   */
  private function ensure(string $mediaBundle): array {
    $this->cache[$mediaBundle] = [];

    $type = $this->entityTypeManager->getStorage('media_type')->load($mediaBundle);
    if (!$type instanceof MediaTypeInterface) {
      return [];
    }
    $sourceField = $type->getSource()->getSourceFieldDefinition($type)?->getName();
    if ($sourceField === NULL) {
      return [];
    }

    try {
      $dir = $this->pathResolver->getPath('module', 'apex_builder_compose');
    }
    catch (\Exception) {
      return [];
    }
    $destination = self::DESTINATION;
    $this->fileSystem->prepareDirectory(
      $destination,
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS,
    );

    $ids = [];
    for ($n = 1; $n <= self::COUNT; $n++) {
      $id = $this->loadOrCreate($mediaBundle, $sourceField, $dir, $destination, $n);
      if ($id !== NULL) {
        $ids[] = $id;
      }
    }
    $this->cache[$mediaBundle] = $ids;

    return $ids;
  }

  /**
   * Loads an existing placeholder media by name, or creates it.
   *
   * @param string $mediaBundle
   *   The media type machine name.
   * @param string $sourceField
   *   The media type's source (image) field name.
   * @param string $moduleDir
   *   The module directory holding the shipped images.
   * @param string $destination
   *   The public destination directory.
   * @param int $n
   *   The placeholder number (1-based).
   *
   * @return int|null
   *   The media id, or NULL when it could not be created.
   */
  private function loadOrCreate(string $mediaBundle, string $sourceField, string $moduleDir, string $destination, int $n): ?int {
    $storage = $this->entityTypeManager->getStorage('media');
    $name = sprintf('APEX Compose placeholder %d', $n);

    $matches = $storage->loadByProperties(['bundle' => $mediaBundle, 'name' => $name]);
    $existing = reset($matches);
    if ($existing !== FALSE) {
      return (int) $existing->id();
    }

    $source = $moduleDir . '/images/placeholder-' . $n . '.png';
    $data = is_file($source) ? file_get_contents($source) : FALSE;
    if ($data === FALSE) {
      return NULL;
    }

    try {
      $file = $this->fileRepository->writeData(
        $data,
        $destination . '/placeholder-' . $n . '.png',
        FileExists::Replace,
      );
      $media = $storage->create([
        'bundle' => $mediaBundle,
        'name' => $name,
        $sourceField => [
          'target_id' => $file->id(),
          'alt' => 'Placeholder image — replace with your own.',
        ],
      ]);
      $media->save();

      return (int) $media->id();
    }
    catch (\Exception) {
      return NULL;
    }
  }

}
