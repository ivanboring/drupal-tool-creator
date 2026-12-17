<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\UpdateRuleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the Update Rule tool.
 */
#[CoversClass(UpdateRuleTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class UpdateRuleToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Merges a new max into a rule found by title; other settings stay.
   */
  public function testSuccessfulExecution(): void {
    $ids = $this->seedRules();
    $tool = $this->runTool('update_rule', ['rule' => 'subtitle length', 'settings' => ['max' => 80]]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame($ids['Subtitle length'], $tool->getOutputValue('rule_id'));
    $this->assertStringContainsString('Updated rule "Subtitle length"', $this->message($tool));
    $this->assertCount(1, $this->ruleSet('article')->get('field_validation_rules'));
    $this->assertEmpty($this->violations('article', ['field_subtitle' => str_repeat('a', 80)], 'field_subtitle'));
    $this->assertNotEmpty($this->violations('article', ['field_subtitle' => str_repeat('a', 81)], 'field_subtitle'));
  }

  /**
   * Roles change alone; the limits stay. [] restores everyone.
   */
  public function testRolesOnly(): void {
    $ids = $this->seedRules();
    $tool = $this->runTool('update_rule', ['rule' => $ids['Capacity limits'], 'roles' => ['Contributor']]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $rule = $this->ruleSet('event')->get('field_validation_rules')[$ids['Capacity limits']];
    $this->assertSame(['contributor'], $rule['roles']);
    $this->assertEquals(500, $rule['data']['max']);

    $this->runTool('update_rule', ['rule' => 'Capacity limits', 'settings' => ['max' => 400]]);
    $rule = $this->ruleSet('event')->get('field_validation_rules')[$ids['Capacity limits']];
    $this->assertSame(['contributor'], $rule['roles'], 'Roles are kept when not given.');

    $this->runTool('update_rule', ['rule' => 'Capacity limits', 'roles' => []]);
    $this->assertSame([], $this->ruleSet('event')->get('field_validation_rules')[$ids['Capacity limits']]['roles']);
  }

  /**
   * Nothing to change, or an unknown rule, fails and lists what exists.
   */
  public function testNothingToChangeAndUnknownRule(): void {
    $this->seedRules();
    $tool = $this->runTool('update_rule', ['rule' => 'Subtitle length']);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('Nothing to change', $this->message($tool));

    $tool = $this->runTool('update_rule', ['rule' => 'Subtitle limit', 'settings' => ['max' => 80]]);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('No rule with id or title "Subtitle limit". Rules: "Subtitle length" (article, id', $this->message($tool));
  }

  /**
   * A missing required input produces a failure result.
   */
  public function testMissingRequiredInputFails(): void {
    $tool = $this->runTool('update_rule', ['settings' => ['max' => 80]]);
    $this->assertFalse($tool->getResult()->isSuccess());
  }

}
