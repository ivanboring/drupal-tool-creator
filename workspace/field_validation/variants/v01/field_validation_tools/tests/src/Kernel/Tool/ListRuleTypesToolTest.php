<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\ListRuleTypesTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the List Rule Types tool.
 */
#[CoversClass(ListRuleTypesTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class ListRuleTypesToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Lists the offered types with ids and summaries, without code-running ones.
   */
  public function testSuccessfulExecution(): void {
    $tool = $this->runTool('list_rule_types', []);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $message = $this->message($tool);
    $this->assertStringContainsString('- Length (length_constraint_rule): text length', $message);
    $this->assertStringContainsString('- Email (email_constraint_rule)', $message);
    $this->assertStringNotContainsString('callback_constraint_rule', $message);
    $this->assertStringNotContainsString('expression_constraint_rule', $message);
    $this->assertSame(46, $tool->getOutputValue('count'));
  }

}
