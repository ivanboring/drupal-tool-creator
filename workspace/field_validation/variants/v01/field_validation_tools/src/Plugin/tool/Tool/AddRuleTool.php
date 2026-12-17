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
 * Plugin implementation of the Add Rule tool.
 */
#[Tool(
  id: 'field_validation_tools_add_rule',
  label: new TranslatableMarkup('Add Rule'),
  description: new TranslatableMarkup('Adds a field validation rule to one field of a content type, so saving content with an invalid value fails. Call field_validation_tools_describe_rule_type first for the settings of the rule type. To change an existing rule use field_validation_tools_update_rule instead.'),
  operation: ToolOperation::Write,
  destructive: FALSE,
  input_definitions: [
    'bundle' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('Content type name or machine name, e.g. "Article" or "article".'),
      required: TRUE,
    ),
    'field_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Field'),
      description: new TranslatableMarkup('Field machine name or label, e.g. "field_subtitle" or "Subtitle"; "title" for the title.'),
      required: TRUE,
    ),
    'rule_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule type'),
      description: new TranslatableMarkup('Rule type id from field_validation_tools_list_rule_types, e.g. "length_constraint_rule", "regex_constraint_rule", "range_constraint_rule", "unique_field_constraint_rule", "email_constraint_rule", "not_blank_constraint_rule".'),
      required: TRUE,
    ),
    'settings' => new InputDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('The rule type\'s settings as an object, e.g. {"max": 60} for Length, {"pattern": "/^[A-Z]{3}-\\d{4}$/"} for Regex, {"min": 1, "max": 500} for Range. Leave empty for types without settings (Email, Unique field, NotBlank).'),
      required: FALSE,
    ),
    'message' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Error message'),
      description: new TranslatableMarkup('Optional text shown when a value fails the rule, e.g. "Keep it short: 60 characters max". Leave empty for the default message.'),
      required: FALSE,
      default_value: '',
    ),
    'title' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule title'),
      description: new TranslatableMarkup('Optional name for the rule, e.g. "Subtitle length". Defaults to the field and rule type.'),
      required: FALSE,
      default_value: '',
    ),
    'roles' => new ListInputDefinition(
      label: new TranslatableMarkup('Roles'),
      description: new TranslatableMarkup('Optional: apply the rule only to users with these roles, by name or id, e.g. ["Contributor"]. Leave empty to apply it to everyone.'),
      required: FALSE,
      default_value: [],
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Role'),
        description: new TranslatableMarkup('A role name or id, e.g. "contributor".'),
      ),
    ),
    'condition_field' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition field'),
      description: new TranslatableMarkup('Optional: apply the rule only when this other field of the same content matches the condition, e.g. "field_featured".'),
      required: FALSE,
      default_value: '',
    ),
    'condition_operator' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition operator'),
      description: new TranslatableMarkup('How condition_field is compared: equals, not_equals, greater_than, less_than, greater_or_equal, less_or_equal, empty, not_empty (e.g. not_empty for "when the Featured checkbox is checked").'),
      required: FALSE,
      constraints: ['Choice' => ['choices' => ['', 'equals', 'not_equals', 'greater_than', 'less_than', 'greater_or_equal', 'less_or_equal', 'empty', 'not_empty']]],
      default_value: '',
    ),
    'condition_value' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Condition value'),
      description: new TranslatableMarkup('The value condition_field is compared with; not needed for empty and not_empty.'),
      required: FALSE,
      default_value: '',
    ),
    'entity_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Entity type'),
      description: new TranslatableMarkup('Entity type id; "node" (content) unless the user names another.'),
      required: FALSE,
      default_value: 'node',
    ),
  ],
  output_definitions: [
    'rule_id' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule id'),
      description: new TranslatableMarkup('Id of the new rule, for field_validation_tools_update_rule or field_validation_tools_delete_rule.'),
    ),
    'rule_set' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule set'),
      description: new TranslatableMarkup('Machine name of the content type\'s rule set, e.g. "node_article".'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class AddRuleTool extends ToolBase {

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
      $entity_type = trim((string) ($values['entity_type'] ?? '')) ?: 'node';
      $bundle = $this->helper->findBundle($entity_type, (string) $values['bundle']);
      $field = $this->helper->findField($entity_type, $bundle, (string) $values['field_name']);
      $type = $this->helper->findRuleType((string) $values['rule_type']);
      $data = $this->helper->buildData($type, $values['settings'] ?? NULL, $values['message'] ?? NULL);
      $roles = $this->helper->findRoles(array_filter((array) ($values['roles'] ?? []), static fn($r): bool => $r !== NULL && $r !== ''));
      $condition = $this->helper->buildCondition($entity_type, $bundle, $values['condition_field'] ?? NULL, $values['condition_operator'] ?? NULL, $values['condition_value'] ?? NULL);
      $fields = $this->helper->fields($entity_type, $bundle);
      $title = trim((string) ($values['title'] ?? '')) ?: sprintf('%s %s', $fields[$field] ?? $field, $this->helper->typeLabel($type));

      $set = $this->helper->ruleSet($entity_type, $bundle, TRUE);
      $existing = [];
      foreach ($set->get('field_validation_rules') ?? [] as $uuid => $rule) {
        if (($rule['field_name'] ?? '') === $field) {
          $existing[] = $this->helper->describeRule($set, (string) $uuid, $rule);
        }
      }
      $config = [
        'id' => $type,
        'title' => $title,
        'weight' => count($set->get('field_validation_rules') ?? []),
        'field_name' => $field,
        'column' => 'value',
        'error_message' => '',
        'roles' => $roles,
        'condition' => $condition,
        'data' => $data,
      ];
      $uuid = $set->addFieldValidationRule($config);
      $set->save();
      $config['uuid'] = $uuid;

      $text = sprintf('Added rule %s It applies to every save from now on.', $this->helper->describeRule($set, $uuid, $config));
      if ($existing) {
        $text .= sprintf(' This field also has: %s Both rules apply; to change an old rule use field_validation_tools_update_rule, to remove it field_validation_tools_delete_rule.', implode(' ', $existing));
      }
      return ExecutableResult::success(
        new TranslatableMarkup('@text', ['@text' => $text]),
        ['rule_id' => $uuid, 'rule_set' => (string) $set->id()],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
