<?php

declare(strict_types=1);

namespace Drupal\apex_builder_assist\Service\Assist;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;

/**
 * Creates once and reuses a shared placeholder image file.
 */
final class PlaceholderImageProvider implements PlaceholderImageProviderInterface {

  /**
   * The public URI of the shared placeholder file.
   */
  private const URI = 'public://apex_builder_assist/placeholder.png';

  /**
   * The resolved file id, or NULL; FALSE until first resolved.
   *
   * @var int|null|false
   */
  private int|null|false $fid = FALSE;

  /**
   * Constructs a PlaceholderImageProvider.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads an existing placeholder file.
   * @param \Drupal\file\FileRepositoryInterface $fileRepository
   *   Writes the placeholder file.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   Prepares the destination directory.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates the shipped placeholder image.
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
  public function placeholder(): ?int {
    if ($this->fid !== FALSE) {
      return $this->fid;
    }
    $this->fid = NULL;

    $storage = $this->entityTypeManager->getStorage('file');
    $existing = $storage->loadByProperties(['uri' => self::URI]);
    $file = reset($existing);
    if ($file !== FALSE) {
      return $this->fid = (int) $file->id();
    }

    try {
      $dir = $this->pathResolver->getPath('module', 'apex_builder_assist');
    }
    catch (\Exception) {
      return NULL;
    }
    $data = is_file($source = $dir . '/images/placeholder.png')
      ? file_get_contents($source)
      : FALSE;
    if ($data === FALSE) {
      return NULL;
    }

    try {
      $directory = 'public://apex_builder_assist';
      $this->fileSystem->prepareDirectory(
        $directory,
        FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS,
      );
      $created = $this->fileRepository->writeData($data, self::URI, FileExists::Replace);
      $created->setPermanent();
      $created->save();

      return $this->fid = (int) $created->id();
    }
    catch (\Exception) {
      return NULL;
    }
  }

}
