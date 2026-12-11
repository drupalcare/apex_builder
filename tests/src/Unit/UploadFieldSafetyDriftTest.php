<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Unit;

use Drupal\Component\Utility\Bytes;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * No apex_builder file or image field accepts SVG or an unbounded size.
 *
 * An SVG on public:// is served by the web server as image/svg+xml, so any
 * script inside it runs on the site's own origin when the file is opened.
 * Core's own file fields leave svg out of their default extensions for that
 * reason, and this suite follows core.
 *
 * An empty max_filesize leaves the PHP upload limit as the only cap
 * (core's FileValidatorSettingsTrait::getFileUploadValidators()), so the field
 * accepts whatever the server happens to allow. Every field here names its
 * own ceiling instead, and no ceiling exceeds MAX_FILESIZE: a cap so high it
 * never binds is an empty cap with extra steps.
 *
 * Scans every field.field.*.yml under modules/apex_builder, whatever
 * directory it sits in, so a new field cannot opt out by living elsewhere.
 * The minimum count is the control: "no field allows svg" is satisfied by a
 * scan that finds no fields at all.
 *
 * Filesystem-only, no Drupal bootstrap.
 */
#[Group('apex_builder')]
final class UploadFieldSafetyDriftTest extends TestCase {

  /**
   * The field types that store an uploaded file.
   */
  private const UPLOAD_TYPES = ['file', 'image'];

  /**
   * File and image fields the suite shipped when this test was written.
   *
   * Two per content type (featured and social image) on 12 types, plus the
   * announcement attachments, the resource file and the case-study logo.
   */
  private const MIN_UPLOAD_FIELDS = 27;

  /**
   * The largest max_filesize any field may set: the resource file's.
   */
  private const MAX_FILESIZE = '200 MB';

  /**
   * No upload field allows svg, and every one sets a max_filesize.
   */
  public function testUploadFieldsRefuseSvgAndCapTheirSize(): void {
    $fields = $this->uploadFields();

    $this->assertGreaterThanOrEqual(self::MIN_UPLOAD_FIELDS, count($fields), sprintf(
      'Found %d file/image fields, expected at least %d. Fewer means the scan '
      . 'stopped finding them, and every assertion below would pass on a '
      . 'short list.',
      count($fields),
      self::MIN_UPLOAD_FIELDS,
    ));

    $problems = [];
    foreach ($fields as $path => $settings) {
      $problems = [...$problems, ...$this->problemsFor($path, $settings)];
    }

    $this->assertSame([], $problems, "Unsafe upload fields:\n  " . implode("\n  ", $problems));
  }

  /**
   * The checker catches each planted defect, and passes a clean field.
   *
   * The control for the scan above: a checker that never reports would make
   * that test green on any tree.
   */
  public function testTheCheckerCatchesPlantedDefects(): void {
    $clean = ['file_extensions' => 'png jpg', 'max_filesize' => '10 MB'];
    $this->assertSame([], $this->problemsFor('clean', $clean));
    $this->assertSame([], $this->problemsFor('at-limit', ['max_filesize' => self::MAX_FILESIZE] + $clean));

    $planted = [
      'svg' => ['file_extensions' => 'png SVG'] + $clean,
      'no extensions' => ['file_extensions' => ''] + $clean,
      'empty size' => ['max_filesize' => ''] + $clean,
      'over the cap' => ['max_filesize' => '500 MB'] + $clean,
      'over the cap in GB' => ['max_filesize' => '1 GB'] + $clean,
      'not a size' => ['max_filesize' => 'lots'] + $clean,
    ];
    foreach ($planted as $label => $settings) {
      $this->assertCount(1, $this->problemsFor($label, $settings), $label);
    }
  }

  /**
   * Lists what is unsafe about one upload field's settings.
   *
   * @param string $path
   *   The label to report the field under.
   * @param array<string, mixed> $settings
   *   The field settings.
   *
   * @return list<string>
   *   One line per problem; empty when the field is safe.
   */
  private function problemsFor(string $path, array $settings): array {
    $problems = [];
    $extensions = preg_split(
      '/\s+/',
      strtolower(trim((string) ($settings['file_extensions'] ?? ''))),
    ) ?: [];
    if (in_array('svg', $extensions, TRUE)) {
      $problems[] = $path . ': file_extensions allows svg';
    }
    if ($extensions === [''] || $extensions === []) {
      $problems[] = $path . ': file_extensions is empty, which allows any extension';
    }

    $size = trim((string) ($settings['max_filesize'] ?? ''));
    if ($size === '') {
      $problems[] = $path . ': max_filesize is empty, so only the PHP limit applies';
    }
    elseif (!Bytes::validate($size)) {
      $problems[] = $path . ': max_filesize "' . $size . '" is not a size';
    }
    elseif (Bytes::toNumber($size) > Bytes::toNumber(self::MAX_FILESIZE)) {
      $problems[] = $path . ': max_filesize ' . $size . ' exceeds ' . self::MAX_FILESIZE;
    }

    return $problems;
  }

  /**
   * Reads the settings of every file or image field config.
   *
   * @return array<string, array<string, mixed>>
   *   Field settings keyed by the path relative to modules/apex_builder.
   */
  private function uploadFields(): array {
    $root = dirname(__DIR__, 3);
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    $fields = [];
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo
        // A CI checkout holds the Drupal install inside the project folder.
        || str_starts_with($file->getPathname(), $root . '/web/')
        || str_starts_with($file->getPathname(), $root . '/vendor/')
        || !preg_match('/^field\.field\..+\.yml$/', $file->getFilename())) {
        continue;
      }
      $config = Yaml::parseFile($file->getPathname());
      if (!is_array($config)
        || !in_array($config['field_type'] ?? NULL, self::UPLOAD_TYPES, TRUE)) {
        continue;
      }
      $settings = $config['settings'] ?? [];
      $fields[substr($file->getPathname(), strlen($root) + 1)] = is_array($settings) ? $settings : [];
    }
    ksort($fields);

    return $fields;
  }

}
