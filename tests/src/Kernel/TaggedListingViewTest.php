<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins what `apex_vl_tagged` does, and what it refuses to do.
 *
 * `apex_vl_tagged` argues on the viewed node's `apex_tags` terms instead of on
 * a bundle, so one View serves "items belonging to this page" on every content
 * type.
 *
 * The assertions are mostly about emptiness: the failure to avoid is a
 * contextual filter whose argument never arrives silently showing everything.
 *
 * Load-bearing keys:
 * - `validate.fail: 'not found'`: a node with no tags makes
 *   Tid::getArgument() return `''`, which the 'none' validator refuses
 *   (ArgumentValidator/None.php:27). Relaxing it to 'ignore' fails
 *   ::testTaglessNodeArgumentIsRefused().
 * - `nid`'s `not: true`: otherwise the page lists itself.
 * - `exception.value` only fails the config pin: isException() is guarded by
 *   `!empty($this->options['exception']['value'])`
 *   (ArgumentPluginBase.php:173). A numeric value would be the real hazard.
 *
 * ::testConfiguredToHardFail() pins the settings by name so a Views UI edit
 * cannot silently relax one.
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class TaggedListingViewTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'options',
    'datetime',
    'image',
    'file',
    'link',
    'node',
    'taxonomy',
    'views',
    'apex',
    'apex_builder',
    'apex_builder_article',
  ];

  /**
   * The article that owns the page being viewed.
   */
  private Node $subject;

  /**
   * The term the subject and the sibling share.
   */
  private Term $shared;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installSchema('node', ['node_access']);

    $this->container->get('config.installer')->installOptionalConfig();

    $this->shared = $this->term('Housing');
    $other = $this->term('Transport');

    $this->subject = $this->article('The subject', [$this->shared]);
    // The fixture: one article shares a tag with the subject, one does not.
    $this->article('Shares a tag', [$this->shared, $other]);
    $this->article('Shares nothing', [$other]);
  }

  /**
   * The View installs from optional config with a block display.
   *
   * The block display is the part that matters operationally: a section is a
   * `viewsreference` field whose `plugin_types` is `block: block`, so a View
   * with only a page display cannot be referenced by one at all.
   */
  public function testInstallsWithBlockDisplay(): void {
    $view = Views::getView('apex_vl_tagged');
    $this->assertNotNull($view, 'apex_vl_tagged installed from optional config.');

    $displays = $view->storage->get('display');
    $this->assertArrayHasKey('block_1', $displays);
    $this->assertSame('block', $displays['block_1']['display_plugin']);
  }

  /**
   * The settings that keep a missing argument a hard fail.
   *
   * @see self::testTaglessNodeArgumentIsRefused()
   */
  public function testConfiguredToHardFail(): void {
    $arguments = Views::getView('apex_vl_tagged')
      ->storage->get('display')['default']['display_options']['arguments'];

    $this->assertSame(['nid', 'apex_tags_target_id'], array_keys($arguments));

    foreach ($arguments as $id => $argument) {
      $this->assertSame('default', $argument['default_action'], $id);
      $this->assertSame('not found', $argument['validate']['fail'], $id);
      // The exception must never be a value a real argument can take.
      $this->assertSame('all', $argument['exception']['value'], $id);
    }

    // Only apex_tx_tags terms may pass, or a page's apex_category term would
    // argue this View too.
    $tags = $arguments['apex_tags_target_id']['default_argument_options'];
    $this->assertTrue($tags['node']);
    $this->assertTrue($tags['limit']);
    $this->assertSame(['apex_tx_tags' => 'apex_tx_tags'], $tags['vids']);
    $this->assertSame('+', $tags['anyall']);

    // The node argument exists to exclude the page you are already on.
    $this->assertTrue($arguments['nid']['not']);
  }

  /**
   * With a node and its tag, it lists the sharers and excludes the page itself.
   */
  public function testListsNodesSharingTheSameTag(): void {
    $titles = $this->titlesFor([
      (string) $this->subject->id(),
      (string) $this->shared->id(),
    ]);

    $this->assertSame(['Shares a tag'], $titles);
  }

  /**
   * A node whose tags nobody shares lists nothing and does not fail.
   *
   * The argument existed and the query ran, which distinguishes this from
   * ::testTaglessNodeArgumentIsRefused().
   */
  public function testAnUnsharedTagListsNothing(): void {
    $lonely = $this->term('Nobody else');
    $node = $this->article('On its own', [$lonely]);

    $view = $this->execute([(string) $node->id(), (string) $lonely->id()]);

    $this->assertSame([], $this->titles($view));
    $this->assertArrayNotHasKey('fail', $view->build_info);
  }

  /**
   * A node with NO tags is refused, rather than shown the whole site.
   *
   * `Tid::getArgument()` returns `''` for a node carrying no term; with
   * `validate.fail` relaxed to 'ignore' every other article would be listed.
   */
  public function testTaglessNodeArgumentIsRefused(): void {
    $untagged = $this->article('Carries no tag', []);

    $view = $this->execute([(string) $untagged->id(), '']);

    $this->assertSame([], $this->titles($view));
    $this->assertTrue(
      $view->build_info['fail'] ?? FALSE,
      'An empty tag argument must hard-fail the View, not list everything.'
    );
  }

  /**
   * With no argument at all — a block off a node page — nothing renders.
   */
  public function testNoArgumentAtAllIsRefused(): void {
    $view = $this->execute([]);

    $this->assertSame([], $this->titles($view));
    $this->assertTrue(
      $view->build_info['fail'] ?? FALSE,
      'A block with no argument source must hard-fail.'
    );
  }

  /**
   * Executes the block display with the given arguments.
   *
   * @param list<string> $arguments
   *   Positional arguments: node id, then term id(s).
   *
   * @return \Drupal\views\ViewExecutable
   *   The executed view.
   */
  private function execute(array $arguments): ViewExecutable {
    $view = Views::getView('apex_vl_tagged');
    $view->setDisplay('block_1');
    $view->setArguments($arguments);
    $view->execute();

    return $view;
  }

  /**
   * Executes the block display and returns the titles it listed.
   *
   * @param list<string> $arguments
   *   Positional arguments: node id, then term id(s).
   *
   * @return list<string>
   *   The node titles in result order.
   */
  private function titlesFor(array $arguments): array {
    return $this->titles($this->execute($arguments));
  }

  /**
   * Reads the node titles out of an executed view's result.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The executed view.
   *
   * @return list<string>
   *   The node titles in result order.
   */
  private function titles(ViewExecutable $view): array {
    return array_map(
      static fn ($row): string => (string) $row->_entity->label(),
      $view->result
    );
  }

  /**
   * Creates a published article filed under the given terms.
   *
   * @param string $title
   *   The article title.
   * @param list<\Drupal\taxonomy\Entity\Term> $terms
   *   The terms it is filed under.
   *
   * @return \Drupal\node\Entity\Node
   *   The saved article.
   */
  private function article(string $title, array $terms): Node {
    $node = Node::create([
      'type' => 'apex_article',
      'title' => $title,
      'status' => 1,
      'uid' => 0,
      'apex_summary' => $title . ' summary.',
      'apex_tags' => array_map(
        static fn (Term $term): array => ['target_id' => $term->id()],
        $terms
      ),
    ]);
    $node->save();

    return $node;
  }

  /**
   * Creates a tag term.
   *
   * @param string $name
   *   The term name.
   *
   * @return \Drupal\taxonomy\Entity\Term
   *   The saved term.
   */
  private function term(string $name): Term {
    $term = Term::create(['vid' => 'apex_tx_tags', 'name' => $name]);
    $term->save();

    return $term;
  }

}
