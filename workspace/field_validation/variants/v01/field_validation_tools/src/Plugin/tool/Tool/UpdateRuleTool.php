<?php

declare(strict_types=1);

namespace Drupal\field_validation_tools\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_validation_tools\FieldValidationToolsHelper;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the Update Rule tool.
 */
#[Tool(
  id: 'field_validation_tools_update_rule',
  label: new TranslatableMarkup('Update Rule'),
  description: new TranslatableMarkup('Changes an existing field validation rule: its settings (e.g. a new max), error message, title, roles or condition. Only the inputs you give change; settings are merged into the current ones. Find the rule id with field_validation_tools_list_rules.'),
  operation: ToolOperation::Write,
  destructive: TRUE,
  input_definitions: [
    'rule' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule'),
      description: new TranslatableMarkup('Rule id from field_validation_tools_list_rules, or the rule\'s exact title, e.g. "Subtitle length".'),
      required: TRUE,
    ),
    'settings' => new InputDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('Settings to change, e.g. {"max": 80}. Other settings keep their value.'),
      required: FALSE,
    ),
    'message' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Error message'),
      description: new TranslatableMarkup('New text shown when a value fails the rule.'),
      required: FALSE,
    ),
    'title' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule title'),
      description: new TranslatableMarkup('New name for the rule.'),
      required: FALSE,
    ),
    'roles' => new ListInputDefinition(
      label: new TranslatableMarkup('Roles'),
      description: new TranslatableMarkup('Apply the rule only to users with these roles, e.g. ["Contributor"]; [] makes it apply to everyone again. Leave out to keep the current roles.'),
      required: FALSE,
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Role'),
        description: new TranslatableMarkup('A role name or id, e.g. "contributor".'),
      ),
    ),
    'condition_field' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition field'),
      description: new TranslatableMarkup('New condition: apply the rule only when this other field matches, e.g. "field_featured".'),
      required: FALSE,
    ),
    'condition_operator' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition operator'),
      description: new TranslatableMarkup('equals, not_equals, greater_than, less_than, greater_or_equal, less_or_equal, empty, not_empty; "none" removes the condition.'),
      required: FALSE,
      constraints: ['Choice' => ['choices' => ['', 'none', 'equals', 'not_equals', 'greater_than', 'less_than', 'greater_or_equal', 'less_or_equal', 'empty', 'not_empty']]],
    ),
    'condition_value' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition value'),
      description: new TranslatableMarkup('The value condition_field is compared with; not needed for empty and not_empty.'),
      required: FALSE,
    ),
  ],
  output_definitions: [
    'rule_id' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule id'),
      description: new TranslatableMarkup('Id of the updated rule.'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class UpdateRuleTool extends ToolBase {

  /**
   * The shared field validation tool helper.
   */
  protected FieldValidationToolsHelper $helper;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->helper = $container->get('field_validation_tools.helper');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    try {
      [$set, $uuid] = $this->helper->findRule((string) $values['rule']);
      $entity_type = (string) $set->getAttachedEntityType();
      $bundle = (string) $set->getAttachedBundle();
      $rules = $set->get('field_validation_rules');
      $rule = $rules[$uuid];
      $before = $rule;

      $given = static fn(string $key): bool => isset($values[$key]) && $values[$key] !== '' && $values[$key] !== [];
      $changes_roles = array_key_exists('roles', $values) && $values['roles'] !== NULL;
      if (!$given('settings') && !$given('message') && !$given('title') && !$changes_roles && !$given('condition_field') && !$given('condition_operator')) {
        throw new \InvalidArgumentException('Nothing to change: give settings, message, title, roles or a condition. The rule is now: ' . $this->helper->describeRule($set, $uuid, $rule));
      }
      if ($given('settings') || $given('message')) {
        $rule['data'] = $this->helper->buildData((string) $rule['id'], $values['settings'] ?? NULL, $values['message'] ?? NULL, $rule['data'] ?? []);
      }
      if ($given('title')) {
        $rule['title'] = trim((string) $values['title']);
      }
      if ($changes_roles) {
        $rule['roles'] = $this->helper->findRoles(array_filter((array) $values['roles'], static fn($r): bool => $r !== NULL && $r !== ''));
      }
      if ($given('condition_field') || $given('condition_operator')) {
        $operator = $values['condition_operator'] ?? NULL;
        $field = $values['condition_field'] ?? NULL;
        if ($operator === 'none') {
          $rule['condition'] = [];
        }
        else {
          $current = $rule['condition'] ?? [];
          $rule['condition'] = $this->helper->buildCondition(
            $entity_type,
            $bundle,
            $given('condition_field') ? $field : ($current['field'] ?? NULL),
            $given('condition_operator') ? $operator : ($current['operator'] ?? NULL),
            $values['condition_value'] ?? ($current['value'] ?? ''),
          );
        }
      }

      if ($rule == $before) {
        return ExecutableResult::success(
          new TranslatableMarkup('Rule @rule was already like that; nothing changed.', ['@rule' => $this->helper->describeRule($set, $uuid, $rule)]),
          ['rule_id' => $uuid],
        );
      }
      $rules[$uuid] = $rule;
      $set->set('field_validation_rules', $rules)->save();
      return ExecutableResult::success(
        new TranslatableMarkup('Updated rule @rule It applies to every save from now on.', ['@rule' => $this->helper->describeRule($set, $uuid, $rule)]),
        ['rule_id' => $uuid],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
