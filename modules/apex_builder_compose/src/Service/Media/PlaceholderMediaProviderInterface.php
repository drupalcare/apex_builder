<?php

declare(strict_types=1);

namespace Drupal\apex_builder_compose\Service\Media;

/**
 * Supplies placeholder media for the image slots the AI never fills.
 *
 * The AI writes text and leaves image references empty; this fills them with a
 * small rotating set of shipped placeholder images so a composed page reads as
 * complete, and the editor swaps in real media afterwards. Placeholders are
 * created once per image media type and reused.
 */
interface PlaceholderMediaProviderInterface {

  /**
   * A placeholder media id of the given type for one image slot.
   *
   * @param string $mediaBundle
   *   The media type the image field references (e.g. 'pb_media_image').
   * @param int $index
   *   The slot index; placeholders rotate so a page is not monotonous.
   *
   * @return int|null
   *   A placeholder media entity id, or NULL when placeholders cannot be
   *   provided for this media type (so the slot is left empty).
   */
  public function placeholder(string $mediaBundle, int $index): ?int;

}
