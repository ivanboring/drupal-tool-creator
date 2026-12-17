<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\DescribeRuleTypeTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the Describe Rule Type tool.
 */
#[CoversClass(DescribeRuleTypeTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class DescribeRuleTypeToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Describes a type found by its label, with settings and an example.
   */
  public function testSuccessfulExecution(): void {
    $tool = $this->runTool('describe_rule_type', ['rule_type' => 'Length']);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame('length_constraint_rule', $tool->getOutputValue('rule_type'));
    $message = $this->message($tool);
    $this->assertStringContainsString('- max: the maximum', $message);
    $this->assertStringContainsString('settings {"max":60}', $message);
    $this->assertStringContainsString('it fills the message settings maxMessage, minMessage, exactMessage', $message);
    $this->assertStringNotContainsString('validate_mode', $message);
  }

  /**
   * Code-running types are refused with a reason to pass on.
   */
  public function testCodeRunningTypesAreRefused(): void {
    foreach (['callback', 'Expression constraint'] as $ref) {
      $tool = $this->runTool('describe_rule_type', ['rule_type' => $ref]);
      $this->assertFalse($tool->getResult()->isSuccess(), $ref);
      $this->assertStringContainsString('cannot be added with these tools', $this->message($tool));
    }
  }

  /**
   * An unknown type names close matches.
   */
  public function testUnknownTypeNamesCloseMatches(): void {
    $tool = $this->runTool('describe_rule_type', ['rule_type' => 'unique']);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('Did you mean: Unique field (unique_field_constraint_rule)?', $this->message($tool));
  }

  /**
   * A missing required input produces a failure result.
   */
  public function testMissingRequiredInputFails(): void {
    $tool = $this->runTool('describe_rule_type', []);
    $this->assertFalse($tool->getResult()->isSuccess());
  }

}
