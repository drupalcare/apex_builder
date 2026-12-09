<?php

declare(strict_types=1);

namespace Drupal\apex_builder_event\Helper;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds the parts of the event date tile (family NEW 1).
 *
 * The tile is a visual of the start date: a big day and a small month. The
 * visible parts are decoration; the spoken text is the `label`, a full date
 * (or range) in the site's own language. Month names come from core's date
 * formatter, so they are translated.
 */
final class EventTileBuilder {

  use StringTranslationTrait;

  /**
   * Constructs the builder.
   */
  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * Builds the tile parts.
   *
   * @param int $start
   *   The start, as a timestamp.
   * @param int|null $end
   *   The end, as a timestamp, or NULL for a one-day event.
   * @param string $zone
   *   The time zone the dates are shown in.
   * @param bool $with_year
   *   TRUE to add the year to the month line ("Nov 2026").
   * @param bool $range
   *   TRUE to show a range ("12-13") when the event spans days of one month.
   *
   * @return array{day: string, month: string, datetime: string, label: string}
   *   The visible day, the visible month line, the machine date and the
   *   spoken label.
   */
  public function build(int $start, ?int $end, string $zone, bool $with_year, bool $range): array {
    $day = $this->format($start, 'j', $zone);
    $month = $this->format($start, $with_year ? 'M Y' : 'M', $zone);
    $label = $this->format($start, 'j F Y', $zone);

    if ($end !== NULL && $this->format($end, 'Y-m-d', $zone) > $this->format($start, 'Y-m-d', $zone)) {
      if ($this->format($end, 'Y-m', $zone) === $this->format($start, 'Y-m', $zone)) {
        // One month: "12 to 13 November 2026", tile "12-13".
        $endDay = $this->format($end, 'j', $zone);
        $label = (string) $this->t('@start to @end', [
          '@start' => $day,
          '@end' => $this->format($end, 'j F Y', $zone),
        ]);
        if ($range) {
          $day .= "\u{2013}" . $endDay;
        }
      }
      else {
        $label = (string) $this->t('@start to @end', [
          '@start' => $label,
          '@end' => $this->format($end, 'j F Y', $zone),
        ]);
      }
    }

    return [
      'day' => $day,
      'month' => $month,
      'datetime' => $this->format($start, 'Y-m-d', $zone),
      'label' => $label,
    ];
  }

  /**
   * Formats a timestamp with a custom pattern in a zone.
   */
  private function format(int $timestamp, string $pattern, string $zone): string {
    return $this->dateFormatter->format($timestamp, 'custom', $pattern, $zone);
  }

}
