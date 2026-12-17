<?php

declare(strict_types=1);

namespace Drupal\Tests\field_validation_tools\Kernel;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field_validation\FieldValidationRuleSetInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\tool\Tool\ToolInterface;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Boots field_validation with a few content types and seeds rules.
 */
abstract class FieldValidationToolsKernelTestBase extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'tool',
    'field_validation',
    'field_validation_tools',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'node', 'filter']);
    $this->toolManager = $this->container->get('plugin.manager.tool');

    // Take uid 1 so test accounts are never the superuser.
    User::create(['name' => 'superuser', 'status' => 1])->save();
    Role::create(['id' => 'contributor', 'label' => 'Contributor'])->save();
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();

    $types = [
      'article' => ['Article', ['field_subtitle' => ['string', 'Subtitle'], 'field_summary' => ['string_long', 'Summary'], 'field_featured' => ['boolean', 'Featured']]],
      'event' => ['Event', ['field_capacity' => ['integer', 'Capacity']]],
      'book' => ['Book', ['field_isbn' => ['string', 'ISBN']]],
    ];
    foreach ($types as $bundle => [$label, $fields]) {
      NodeType::create(['type' => $bundle, 'name' => $label])->save();
      foreach ($fields as $name => [$type, $field_label]) {
        if (!FieldStorageConfig::loadByName('node', $name)) {
          FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => $type])->save();
        }
        FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => $bundle, 'label' => $field_label])->save();
      }
    }
  }

  /**
   * Makes a user with the given permissions (and roles) the current user.
   *
   * @param string[] $permissions
   *   The permissions.
   * @param string[] $roles
   *   Extra roles.
   */
  protected function actAs(array $permissions, array $roles = []): UserInterface {
    $rid = 'r' . count(Role::loadMultiple());
    $role = Role::create(['id' => $rid, 'label' => $rid]);
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    $user = User::create(['name' => 'user_' . $rid, 'status' => 1, 'roles' => [$rid, ...$roles]]);
    $user->save();
    $this->container->get('current_user')->setAccount($user);
    return $user;
  }

  /**
   * Runs a tool as the current user and returns it.
   *
   * @param string $name
   *   The tool name without the module prefix.
   * @param array $inputs
   *   The input values.
   */
  protected function runTool(string $name, array $inputs): ToolInterface {
    /** @var \Drupal\tool\Tool\ToolInterface $tool */
    $tool = $this->toolManager->createInstance('field_validation_tools_' . $name);
    foreach ($inputs as $key => $value) {
      $tool->setInputValue($key, $value);
    }
    $tool->execute();
    return $tool;
  }

  /**
   * The result message as an agent reads it.
   */
  protected function message(ToolInterface $tool): string {
    return PlainTextOutput::renderFromHtml((string) $tool->getResult()->getMessage());
  }

  /**
   * Seeds "Subtitle length" (article, max 60) and the two event rules.
   *
   * @return array<string, string>
   *   Rule ids keyed by title.
   */
  protected function seedRules(): array {
    $ids = [];
    $rules = [
      'article' => [['length_constraint_rule', 'Subtitle length', 'field_subtitle', ['max' => 60]]],
      'event' => [
        ['range_constraint_rule', 'Capacity limits', 'field_capacity', ['min' => 1, 'max' => 500]],
        ['length_constraint_rule', 'Event title length', 'title', ['max' => 100]],
      ],
    ];
    $storage = $this->container->get('entity_type.manager')->getStorage('field_validation_rule_set');
    foreach ($rules as $bundle => $list) {
      $set = $storage->create(['name' => "node_$bundle", 'label' => "node $bundle validation", 'entity_type' => 'node', 'bundle' => $bundle]);
      foreach ($list as $w => [$plugin, $title, $field, $data]) {
        $ids[$title] = $set->addFieldValidationRule([
          'id' => $plugin, 'title' => $title, 'weight' => $w, 'field_name' => $field,
          'column' => 'value', 'error_message' => '', 'roles' => [], 'condition' => [], 'data' => $data,
        ]);
      }
      $set->save();
    }
    return $ids;
  }

  /**
   * Reloads a rule set.
   */
  protected function ruleSet(string $bundle): ?FieldValidationRuleSetInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('field_validation_rule_set');
    $storage->resetCache();
    return $storage->load("node_$bundle");
  }

  /**
   * The violation messages on a field of an unsaved node.
   *
   * @return string[]
   *   The messages; empty when the value is valid.
   */
  protected function violations(string $bundle, array $values, string $field): array {
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    $node = Node::create($values + ['type' => $bundle, 'title' => 'Check', 'uid' => 1]);
    $out = [];
    foreach ($node->validate() as $violation) {
      if (explode('.', $violation->getPropertyPath())[0] === $field) {
        $out[] = strip_tags((string) $violation->getMessage());
      }
    }
    return $out;
  }

}
