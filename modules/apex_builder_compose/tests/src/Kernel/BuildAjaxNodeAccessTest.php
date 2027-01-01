<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_compose\Kernel;

use Drupal\apex_builder_compose\Hook\ApexBuilderComposeHooks;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AccountInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Build re-asserts node access, not only the compose permission.
 *
 * Build saves the node, so an account holding "use apex builder ai compose"
 * but not create (new page) or update (existing page) access is refused.
 * Each refusal has a control: the same call with the node permission added
 * gets past the gate (to the "add a title" warning, as no title is posted).
 */
#[Group('apex_builder_compose')]
#[RunTestsInSeparateProcesses]
final class BuildAjaxNodeAccessTest extends KernelTestBase {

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
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    NodeType::create(['type' => 'landing', 'name' => 'Landing'])->save();
  }

  /**
   * A new page needs create access on its bundle.
   */
  public function testNewPageNeedsCreateAccess(): void {
    $node = Node::create(['type' => 'landing', 'title' => 'Draft']);

    $this->actAs(2, ['use apex builder ai compose', 'access content']);
    $this->assertDenied($node);

    $this->actAs(3, [
      'use apex builder ai compose',
      'access content',
      'create landing content',
    ]);
    $this->assertAllowed($node);
  }

  /**
   * An existing page needs update access.
   */
  public function testExistingPageNeedsUpdateAccess(): void {
    $node = Node::create(['type' => 'landing', 'title' => 'Live', 'uid' => 0]);
    $node->save();

    // Create access on the bundle is not enough to rebuild someone's page.
    $this->actAs(4, [
      'use apex builder ai compose',
      'access content',
      'create landing content',
    ]);
    $this->assertDenied($node);

    $this->actAs(5, [
      'use apex builder ai compose',
      'access content',
      'edit any landing content',
    ]);
    $this->assertAllowed($node);
  }

  /**
   * Sets the current user to an account holding exactly these permissions.
   *
   * A stand-in account, so the test needs no compose module install to make
   * its permission valid. A distinct uid per call keeps node access's static
   * cache from answering for a previous account.
   *
   * @param int $uid
   *   The account id.
   * @param list<string> $permissions
   *   The permissions it holds.
   */
  private function actAs(int $uid, array $permissions): void {
    $account = $this->createMock(AccountInterface::class);
    $account->method('id')->willReturn($uid);
    $account->method('isAuthenticated')->willReturn(TRUE);
    $account->method('isAnonymous')->willReturn(FALSE);
    $account->method('getRoles')->willReturn(['authenticated']);
    $account->method('hasPermission')->willReturnCallback(
      static fn(string $permission): bool => in_array($permission, $permissions, TRUE),
    );
    $this->container->get('current_user')->setAccount($account);
  }

  /**
   * Calls buildAjax for a node form holding the node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node on the form.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The response.
   */
  private function build(NodeInterface $node): AjaxResponse {
    $formObject = $this->createMock(EntityFormInterface::class);
    $formObject->method('getEntity')->willReturn($node);
    $formState = (new FormState())
      ->setFormObject($formObject)
      // The node form sends this. Without it Build stops before the access
      // check.
      ->setUserInput(['changed' => (string) $node->getChangedTime()]);
    $form = [];

    return ApexBuilderComposeHooks::buildAjax($form, $formState);
  }

  /**
   * Asserts buildAjax refuses the node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node on the form.
   */
  private function assertDenied(NodeInterface $node): void {
    try {
      $this->build($node);
      $this->fail('buildAjax must refuse without node access.');
    }
    catch (AccessDeniedHttpException) {
      $this->addToAssertionCount(1);
    }
  }

  /**
   * Asserts buildAjax gets past the access gate.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node on the form.
   */
  private function assertAllowed(NodeInterface $node): void {
    $commands = $this->build($node)->getCommands();
    $this->assertCount(1, $commands);
    $this->assertStringContainsString(
      'Add a title',
      (string) ($commands[0]['message'] ?? ''),
    );
  }

}
