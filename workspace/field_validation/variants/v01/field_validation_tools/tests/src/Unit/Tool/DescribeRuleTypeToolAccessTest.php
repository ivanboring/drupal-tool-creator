<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Unit\Tool;

use Drupal\Tests\UnitTestCase;
use Drupal\field_validation_tools\Plugin\tool\Tool\DescribeRuleTypeTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests access control for the Describe Rule Type tool.
 */
#[CoversClass(DescribeRuleTypeTool::class)]
#[Group('field_validation_tools')]
final class DescribeRuleTypeToolAccessTest extends UnitTestCase {

  use ToolAccessTestTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpAccessContainer();
  }

  /**
   * The tool declares the permission the user approved.
   */
  public function testDeclaresApprovedPermission(): void {
    $this->assertSame('administer field validation rule set', $this->definitionOf(DescribeRuleTypeTool::class)->getPermission());
  }

  /**
   * Allowed with the permission; checkAccess() adds no further condition.
   */
  public function testAllowedWithPermission(): void {
    $account = $this->accountWith(['administer field validation rule set']);
    $this->assertTrue($this->permissionAllows(DescribeRuleTypeTool::class, $account));
    $this->assertTrue($this->invokeCheckAccess($this->buildTool(DescribeRuleTypeTool::class, $account), [], $account));
  }

  /**
   * Denied without it, even for a user who can edit content.
   */
  public function testDeniedWithoutPermission(): void {
    $account = $this->accountWith(['access content', 'bypass node access', 'administer content types']);
    $this->assertFalse($this->permissionAllows(DescribeRuleTypeTool::class, $account));
  }

}
