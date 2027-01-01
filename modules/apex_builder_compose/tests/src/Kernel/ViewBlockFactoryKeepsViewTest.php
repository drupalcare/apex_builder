<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\Model\ViewSpec;
use Drupal\apex_builder_compose\Model\VvjPattern;
use Drupal\apex_builder_compose\Service\Vvj\ViewBlockFactory;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Building one page never deletes the View another page already shows.
 *
 * The View id holds only the content type, pattern and count, so two pages
 * that ask for the same combination meet on one id. The second Build must not
 * delete the first page's View, or a site builder's change to it is lost.
 *
 * Asserts only that the first View survives. Whether the second page reuses it
 * or gets its own is a design choice this test leaves open.
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class ViewBlockFactoryKeepsViewTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'views',
  ];

  /**
   * The first page's View, and a change made to it, survive another Build.
   */
  public function testSecondPageKeepsFirstPagesView(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    // Core's own list style, so the test needs no VVJ module.
    $pattern = new VvjPattern('vvja', 'Accordion', 'purpose', 'default', NULL, TRUE);
    $factory = new ViewBlockFactory(
      $this->container->get('entity_type.manager'),
      $this->container->get('entity_field.manager'),
    );

    $first = $factory->create(new ViewSpec($pattern, 'event', 6));
    $this->assertIsArray($first, 'Control: the first page got a View.');
    $view = View::load($first['view_id']);
    $this->assertNotNull($view);
    $uuid = $view->uuid();
    $view->set('label', 'Changed by a site builder')->save();

    // Control: a page asking for another count leaves the first View alone.
    $other = $factory->create(new ViewSpec($pattern, 'event', 3));
    $this->assertIsArray($other);
    $this->assertNotSame($first['view_id'], $other['view_id']);
    $this->assertSame('Changed by a site builder', View::load($first['view_id'])?->label());

    // A second page asks for the same type, pattern and count.
    $second = $factory->create(new ViewSpec($pattern, 'event', 6));
    $this->assertIsArray($second, 'Control: the second page got a View.');

    $kept = View::load($first['view_id']);
    $this->assertSame(
      [$uuid, 'Changed by a site builder'],
      [$kept?->uuid(), $kept?->label()],
      'The first page still shows the same View, with the change made to it.',
    );
  }

}
