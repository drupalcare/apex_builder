<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_builder_faq\Kernel;

use Drupal\apex_builder_faq\Schema\FaqMainEntityTag;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The FAQPage mainEntity tag keeps question and answer as one string.
 *
 * Needs checking at the release gate: the nested array shape the tag stores.
 */
#[Group('apex_builder_faq')]
#[RunTestsInSeparateProcesses]
final class FaqAnswerStaysWholeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'token',
    'metatag',
    'schema_metatag',
    'schema_qa_page',
    'apex_builder_faq',
  ];

  /**
   * The alter hook points the tag at the subclass.
   */
  public function testTagClassIsSwapped(): void {
    $definition = $this->container->get('plugin.manager.metatag.tag')
      ->getDefinition('schema_qa_page_main_entity');
    $this->assertSame(FaqMainEntityTag::class, $definition['class']);
  }

  /**
   * An answer with commas is output as one string, not a list.
   */
  public function testAnswerWithCommasIsOneString(): void {
    $tag = $this->container->get('plugin.manager.metatag.tag')
      ->createInstance('schema_qa_page_main_entity');
    $answer = 'Yes, it is free, and it stays free.';
    $tag->setValue(serialize([
      '@type' => 'Question',
      'name' => 'Is it free, really?',
      'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
    ]));
    $output = $tag->output();
    $content = $output['#attributes']['content'];
    $this->assertSame($answer, $content['acceptedAnswer']['text']);
    $this->assertSame('Is it free, really?', $content['name']);
  }

}
