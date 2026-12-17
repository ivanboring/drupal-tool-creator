<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\DeleteRuleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the Delete Rule tool.
 */
#[CoversClass(DeleteRuleTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class DeleteRuleToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Deletes one rule by title and lists the ones left.
   */
  public function testSuccessfulExecution(): void {
    $ids = $this->seedRules();
    $tool = $this->runTool('delete_rule', ['rule' => 'Capacity limits']);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame(1, $tool->getOutputValue('remaining'));
    $this->assertStringContainsString('Rules left on event: "Event title length"', $this->message($tool));
    $this->assertEmpty($this->violations('event', ['field_capacity' => 5000], 'field_capacity'));
    $this->assertNotEmpty($this->violations('event', ['title' => str_repeat('a', 101)], 'title'));

    $tool = $this->runTool('delete_rule', ['rule' => $ids['Event title length']]);
    $this->assertStringContainsString('event has no validation rules left.', $this->message($tool));
    $this->assertEmpty($this->violations('event', ['title' => str_repeat('a', 101)], 'title'));
    $this->assertCount(1, $this->ruleSet('article')->get('field_validation_rules'));
  }

  /**
   * A missing required input produces a failure result.
   */
  public function testMissingRequiredInputFails(): void {
    $this->seedRules();
    $tool = $this->runTool('delete_rule', []);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertCount(2, $this->ruleSet('event')->get('field_validation_rules'));
  }

}
