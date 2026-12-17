<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\AddRuleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the Add Rule tool.
 */
#[CoversClass(AddRuleTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class AddRuleToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Adds a Length rule by labels; it fires at once.
   */
  public function testSuccessfulExecution(): void {
    $tool = $this->runTool('add_rule', [
      'bundle' => 'Article',
      'field_name' => 'Subtitle',
      'rule_type' => 'length_constraint_rule',
      'settings' => ['max' => 60],
    ]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame('node_article', $tool->getOutputValue('rule_set'));
    $this->assertStringContainsString(sprintf('Added rule "Subtitle Length" (id %s): Length on Subtitle (field_subtitle), max 60.', $tool->getOutputValue('rule_id')), $this->message($tool));
    $this->assertNotEmpty($this->violations('article', ['field_subtitle' => str_repeat('a', 61)], 'field_subtitle'));
    $this->assertEmpty($this->violations('article', ['field_subtitle' => str_repeat('a', 60)], 'field_subtitle'));
  }

  /**
   * The message input becomes the text the user sees.
   */
  public function testCustomMessageIsShown(): void {
    $tool = $this->runTool('add_rule', [
      'bundle' => 'article',
      'field_name' => 'field_subtitle',
      'rule_type' => 'Length',
      'settings' => ['max' => 60],
      'message' => 'Keep it short: 60 characters max',
    ]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertStringContainsString('message "Keep it short: 60 characters max"', $this->message($tool));
    $this->assertSame(['Keep it short: 60 characters max'], $this->violations('article', ['field_subtitle' => str_repeat('a', 61)], 'field_subtitle'));
  }

  /**
   * A bare regex is wrapped in delimiters; match false forbids a word.
   */
  public function testRegexPatterns(): void {
    $tool = $this->runTool('add_rule', ['bundle' => 'event', 'field_name' => 'title', 'rule_type' => 'regex', 'settings' => ['pattern' => 'TBD', 'match' => FALSE]]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertStringContainsString('pattern "/TBD/", match false', $this->message($tool));
    $this->assertNotEmpty($this->violations('event', ['title' => 'Party TBD'], 'title'));
    $this->assertEmpty($this->violations('event', ['title' => 'Party'], 'title'));

    $tool = $this->runTool('add_rule', ['bundle' => 'book', 'field_name' => 'ISBN', 'rule_type' => 'regex', 'settings' => ['pattern' => '/[/']]);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('is not a valid PHP regular expression', $this->message($tool));
  }

  /**
   * Role and condition limits are stored and respected.
   */
  public function testRolesAndCondition(): void {
    $tool = $this->runTool('add_rule', [
      'bundle' => 'article', 'field_name' => 'Summary', 'rule_type' => 'NotBlank',
      'condition_field' => 'Featured', 'condition_operator' => 'not_empty',
    ]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertStringContainsString('only when field_featured not_empty', $this->message($tool));
    $this->assertNotEmpty($this->violations('article', ['field_featured' => 1], 'field_summary'));
    $this->assertEmpty($this->violations('article', ['field_featured' => 0], 'field_summary'));

    $tool = $this->runTool('add_rule', [
      'bundle' => 'event', 'field_name' => 'capacity', 'rule_type' => 'range',
      'settings' => ['min' => 1, 'max' => 500], 'roles' => ['Contributor'],
    ]);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertStringContainsString('Applies to: roles contributor only', $this->message($tool));
    $rule = current($this->ruleSet('event')->get('field_validation_rules'));
    $this->assertSame(['contributor'], $rule['roles']);
  }

  /**
   * Adding to a field with a rule says so; unknown names list valid ones.
   */
  public function testExistingRuleAndBadInputs(): void {
    $this->seedRules();
    $tool = $this->runTool('add_rule', ['bundle' => 'article', 'field_name' => 'field_subtitle', 'rule_type' => 'length', 'settings' => ['max' => 80]]);
    $this->assertTrue($tool->getResult()->isSuccess());
    $this->assertStringContainsString('This field also has: "Subtitle length"', $this->message($tool));

    $cases = [
      [['field_name' => 'Teaser'], 'The article type has no field "Teaser". Its fields: Title (title), Featured (field_featured), Subtitle (field_subtitle)'],
      [['settings' => ['maximum' => 5]], 'The Length rule type has no setting "maximum". Its settings are: min, max'],
      [['settings' => []], 'The Length rule type needs min and/or max in settings'],
      [['roles' => ['Freelancer']], 'No role "Freelancer". Roles:'],
      [['rule_type' => 'callback'], 'cannot be added with these tools'],
    ];
    $base = ['bundle' => 'article', 'field_name' => 'field_subtitle', 'rule_type' => 'length', 'settings' => ['max' => 10]];
    foreach ($cases as [$override, $expected]) {
      $tool = $this->runTool('add_rule', $override + $base);
      $this->assertFalse($tool->getResult()->isSuccess(), $expected);
      $this->assertStringContainsString($expected, $this->message($tool));
    }
    $this->assertCount(2, $this->ruleSet('article')->get('field_validation_rules'));
  }

  /**
   * A missing required input produces a failure result.
   */
  public function testMissingRequiredInputFails(): void {
    $tool = $this->runTool('add_rule', ['bundle' => 'article']);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertNull($this->ruleSet('article'));
  }

}
