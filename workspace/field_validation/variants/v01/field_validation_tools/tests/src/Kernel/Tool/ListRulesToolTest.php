<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel\Tool;

use Drupal\Tests\field_validation_tools\Kernel\FieldValidationToolsKernelTestBase;
use Drupal\field_validation_tools\Plugin\tool\Tool\ListRulesTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests execution of the List Rules tool.
 */
#[CoversClass(ListRulesTool::class)]
#[Group('field_validation_tools')]
#[RunTestsInSeparateProcesses]
final class ListRulesToolTest extends FieldValidationToolsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->actAs(['administer field validation rule set']);
  }

  /**
   * Lists every content type, its fields and rules, also those without rules.
   */
  public function testSuccessfulExecution(): void {
    $ids = $this->seedRules();
    $tool = $this->runTool('list_rules', []);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame(3, $tool->getOutputValue('rule_count'));
    $message = $this->message($tool);
    $this->assertStringContainsString('Event (event). Fields: Title (title), Capacity (field_capacity).', $message);
    $this->assertStringContainsString(sprintf('"Capacity limits" (id %s): Range on Capacity (field_capacity), min 1, max 500. Applies to: all users.', $ids['Capacity limits']), $message);
    $this->assertStringContainsString("Book (book). Fields: Title (title), ISBN (field_isbn).\n  No validation rules.", $message);
  }

  /**
   * One content type, found by a plural label.
   */
  public function testOneBundleByLabel(): void {
    $this->seedRules();
    $tool = $this->runTool('list_rules', ['bundle' => 'Events']);
    $this->assertTrue($tool->getResult()->isSuccess(), $this->message($tool));
    $this->assertSame(2, $tool->getOutputValue('rule_count'));
    $this->assertStringNotContainsString('Subtitle length', $this->message($tool));
  }

  /**
   * An unknown content type lists the real ones.
   */
  public function testUnknownBundleListsBundles(): void {
    $tool = $this->runTool('list_rules', ['bundle' => 'Products']);
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('No content type "Products". Types: Article (article)', $this->message($tool));
  }

}
