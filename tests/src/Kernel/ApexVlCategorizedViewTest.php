<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Pins what `apex_vl_categorised` does, and what it refuses to do.
 *
 * `apex_vl_tagged` argues on `apex_tags` (free-tagging, multi-value); this one
 * argues on `apex_category` (curated, cardinality 1). This View must never be
 * argued by a tag, so the two cannot quietly swap roles
 * (::testTaggedButUncategorizedNodeIsRefused()).
 *
 * The assertions are mostly about emptiness: the failure to avoid is a
 * contextual filter whose argument never arrives silently showing everything.
 *
 * Load-bearing keys:
 * - `validate.fail: 'not found'`: a node with no category makes
 *   Tid::getArgument() return `''`, which the 'none' validator refuses at
 *   ArgumentValidator/None.php:27. Relaxing it to 'ignore' fails
 *   ::testUncategorizedNodeArgumentIsRefused().
 * - `nid`'s `not: true`: otherwise the page lists itself.
 * - `vids`: widening it to include `apex_tx_tags` fails
 *   ::testTaggedButUncategorizedNodeIsRefused().
 */
#[Group('apex_builder')]
#[RunTestsInSeparateProcesses]
final class ApexVlCategorizedViewTest extends KernelTestBase {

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
   * The category the subject and the sibling share.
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

    $this->shared = $this->category('Housing');
    $other = $this->category('Transport');

    $this->subject = $this->article('The subject', $this->shared);
    // The fixture: one article shares the category, one is filed elsewhere.
    $this->article('Shares the category', $this->shared);
    $this->article('Filed elsewhere', $other);
  }

  /**
   * The View installs from optional config with a block display.
   *
   * The block display is the part that matters operationally: a section is a
   * `viewsreference` field whose `plugin_types` is `block: block`, so a View
   * with only a page display cannot be referenced by one at all.
   */
  public function testInstallsWithBlockDisplay(): void {
    $view = Views::getView('apex_vl_categorised');
    $this->assertNotNull(
      $view,
      'apex_vl_categorised installed from optional config.'
    );

    $displays = $view->storage->get('display');
    $this->assertArrayHasKey('block_1', $displays);
    $this->assertSame('block', $displays['block_1']['display_plugin']);
  }

  /**
   * The settings that keep a missing argument a hard fail.
   *
   * @see self::testUncategorizedNodeArgumentIsRefused()
   */
  public function testConfiguredToHardFail(): void {
    $arguments = Views::getView('apex_vl_categorised')
      ->storage->get('display')['default']['display_options']['arguments'];

    $this->assertSame(
      ['nid', 'apex_category_target_id'],
      array_keys($arguments)
    );

    foreach ($arguments as $id => $argument) {
      $this->assertSame('default', $argument['default_action'], $id);
      $this->assertSame('not found', $argument['validate']['fail'], $id);
      // The exception must never be a value a real argument can take.
      $this->assertSame('all', $argument['exception']['value'], $id);
    }

    // Only apex_tx_category terms may pass: Tid::getArgument() walks every
    // taxonomy reference field (Tid.php:173-174) before vids filters
    // (Tid.php:182-190).
    $category = $arguments['apex_category_target_id'];
    $options = $category['default_argument_options'];
    $this->assertTrue($options['node']);
    $this->assertTrue($options['limit']);
    $this->assertSame(
      ['apex_tx_category' => 'apex_tx_category'],
      $options['vids']
    );
    // ',' (share ALL), core's default; the sibling has '+' (share ANY).
    $this->assertSame(',', $options['anyall']);

    // The node argument exists to exclude the page you are already on.
    $this->assertTrue($arguments['nid']['not']);
  }

  /**
   * The cardinality the View's `distinct` comment depends on.
   *
   * `distinct: true` is a no-op while cardinality is 1; the fact is asserted
   * here so the config header cannot rot.
   */
  public function testCategoryIsSingleValuedAndTheViewDeduplicatesAnyway(): void {
    $storage = FieldStorageConfig::loadByName('node', 'apex_category');
    $this->assertNotNull($storage);
    $this->assertSame(1, $storage->getCardinality());

    $query = Views::getView('apex_vl_categorised')
      ->storage->get('display')['default']['display_options']['query'];
    $this->assertTrue($query['options']['distinct']);
  }

  /**
   * With a node and its category, it lists the others and excludes itself.
   */
  public function testListsNodesSharingTheSameCategory(): void {
    $titles = $this->titlesFor([
      (string) $this->subject->id(),
      (string) $this->shared->id(),
    ]);

    $this->assertSame(['Shares the category'], $titles);
  }

  /**
   * A category nobody else is filed under lists nothing and does not fail.
   *
   * The argument existed and the query ran, which distinguishes this from
   * ::testUncategorizedNodeArgumentIsRefused().
   */
  public function testAnUnsharedCategoryListsNothing(): void {
    $lonely = $this->category('Nobody else');
    $node = $this->article('On its own', $lonely);

    $view = $this->execute([(string) $node->id(), (string) $lonely->id()]);

    $this->assertSame([], $this->titles($view));
    $this->assertArrayNotHasKey('fail', $view->build_info);
  }

  /**
   * A node with NO category is refused, rather than shown the whole site.
   *
   * `Tid::getArgument()` returns `''` for a node carrying no term in the
   * limited vocabulary; with `validate.fail` relaxed to 'ignore' every other
   * article would be listed.
   */
  public function testUncategorizedNodeArgumentIsRefused(): void {
    $bare = $this->article('Carries no category', NULL);

    $view = $this->execute([(string) $bare->id(), '']);

    $this->assertSame([], $this->titles($view));
    $this->assertTrue(
      $view->build_info['fail'] ?? FALSE,
      'An empty category argument must hard-fail the View, not list all.'
    );
  }

  /**
   * The viewed node's own category argues the View, with no argument passed.
   *
   * The positive control. Other tests pass the term id positionally, which
   * exercises the argument handler but never `Tid::getArgument()`, the plugin
   * that reads the node off the route (Tid.php:171) and applies the `vids`
   * filter (Tid.php:182-190). Without a node on the route it returns NULL, so a
   * refusal test passes whatever `vids` says.
   */
  public function testTheRouteNodesCategoryArguesTheView(): void {
    $this->putOnRoute($this->subject);

    $view = $this->execute([(string) $this->subject->id()]);

    $this->assertSame(['Shares the category'], $this->titles($view));
  }

  /**
   * A node that has tags but no category argues nothing here.
   *
   * A View argued by one vocabulary is deaf to the other; a slipped `vids`
   * limit would answer with the wrong listing instead of refusing. The
   * argument is resolved from the route because `Tid::getArgument()`'s
   * vocabulary filter is what is on trial.
   *
   * @see self::testTheRouteNodesCategoryArguesTheView()
   */
  public function testTaggedButUncategorizedNodeIsRefused(): void {
    // Same name as the shared category, so a leaking vocabulary limit shows.
    $tag = Term::create(['vid' => 'apex_tx_tags', 'name' => 'Housing']);
    $tag->save();

    $node = Node::create([
      'type' => 'apex_article',
      'title' => 'Tagged only',
      'status' => 1,
      'uid' => 0,
      'apex_summary' => 'Tagged only summary.',
      'apex_tags' => [['target_id' => $tag->id()]],
    ]);
    $node->save();

    $this->putOnRoute($node);

    $view = $this->execute([(string) $node->id()]);

    $this->assertSame([], $this->titles($view));
    $this->assertTrue(
      $view->build_info['fail'] ?? FALSE,
      'A tag must never argue the category View.'
    );
  }

  /**
   * Puts a node on the current route, the way a canonical node page does.
   *
   * `Tid::getArgument()` reads `$this->routeMatch->getParameter('node')`, and
   * a Kernel test's request carries no route until one is put on it.
   *
   * The attributes go on the existing request, not a pushed one: a bare
   * `Request::create()` has no session, and KernelTestBase reads one on
   * teardown (KernelTestBase.php:679).
   *
   * @param \Drupal\node\Entity\Node $node
   *   The node to make current.
   */
  private function putOnRoute(Node $node): void {
    $request = $this->container->get('request_stack')->getCurrentRequest();
    $this->assertInstanceOf(Request::class, $request);

    $request->attributes->set(
      RouteObjectInterface::ROUTE_OBJECT,
      new Route('/node/{node}')
    );
    $request->attributes->set(
      RouteObjectInterface::ROUTE_NAME,
      'entity.node.canonical'
    );
    $request->attributes->set('node', $node);

    // The route match is cached; a stale one would answer with no node.
    $this->container->get('current_route_match')->resetRouteMatch();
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
   *   Positional arguments: node id, then term id.
   *
   * @return \Drupal\views\ViewExecutable
   *   The executed view.
   */
  private function execute(array $arguments): ViewExecutable {
    $view = Views::getView('apex_vl_categorised');
    $view->setDisplay('block_1');
    $view->setArguments($arguments);
    $view->execute();

    return $view;
  }

  /**
   * Executes the block display and returns the titles it listed.
   *
   * @param list<string> $arguments
   *   Positional arguments: node id, then term id.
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
   * Creates a published article filed under the given category.
   *
   * @param string $title
   *   The article title.
   * @param \Drupal\taxonomy\Entity\Term|null $term
   *   The category it is filed under, or NULL for none.
   *
   * @return \Drupal\node\Entity\Node
   *   The saved article.
   */
  private function article(string $title, ?Term $term): Node {
    $node = Node::create([
      'type' => 'apex_article',
      'title' => $title,
      'status' => 1,
      'uid' => 0,
      'apex_summary' => $title . ' summary.',
      'apex_category' => $term === NULL
        ? []
        : [['target_id' => $term->id()]],
    ]);
    $node->save();

    return $node;
  }

  /**
   * Creates a category term.
   *
   * @param string $name
   *   The term name.
   *
   * @return \Drupal\taxonomy\Entity\Term
   *   The saved term.
   */
  private function category(string $name): Term {
    $term = Term::create(['vid' => 'apex_tx_category', 'name' => $name]);
    $term->save();

    return $term;
  }

}
