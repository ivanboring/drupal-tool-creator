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
use Drupal\tool\TypedData\OutputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the List Rules tool.
 */
#[Tool(
  id: 'field_validation_tools_list_rules',
  label: new TranslatableMarkup('List Rules'),
  description: new TranslatableMarkup('Lists content types with their fields (machine names) and the field validation rules on each, with rule ids, settings, roles and conditions. Use it to answer questions about validation, to find field names before field_validation_tools_add_rule, and to find a rule id before field_validation_tools_update_rule or field_validation_tools_delete_rule.'),
  operation: ToolOperation::Read,
  destructive: FALSE,
  input_definitions: [
    'bundle' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content type'),
      description: new TranslatableMarkup('Only this content type, by name or machine name, e.g. "Event". Leave empty for all content types, including those without rules.'),
      required: FALSE,
      default_value: '',
    ),
    'entity_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Entity type'),
      description: new TranslatableMarkup('Entity type id; "node" (content) unless the user names another, e.g. "taxonomy_term".'),
      required: FALSE,
      default_value: 'node',
    ),
  ],
  output_definitions: [
    'rule_count' => new OutputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Rule count'),
      description: new TranslatableMarkup('Number of rules listed.'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class ListRulesTool extends ToolBase {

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
      $ref = trim((string) ($values['bundle'] ?? ''));
      $labels = $this->helper->bundles($entity_type);
      $bundles = $ref !== '' ? [$this->helper->findBundle($entity_type, $ref)] : array_keys($labels);
      $count = 0;
      $blocks = [];
      foreach ($bundles as $bundle) {
        $block = [sprintf('%s (%s). Fields: %s.', $labels[$bundle] ?? $bundle, $bundle, $this->helper->fieldList($entity_type, $bundle))];
        $set = $this->helper->ruleSet($entity_type, $bundle);
        $rules = $set ? ($set->get('field_validation_rules') ?? []) : [];
        if (!$rules) {
          $block[] = '  No validation rules.';
        }
        foreach ($rules as $uuid => $rule) {
          $block[] = '  - ' . $this->helper->describeRule($set, (string) $uuid, $rule);
          $count++;
        }
        $blocks[] = implode("\n", $block);
      }
      return ExecutableResult::success(
        new TranslatableMarkup("@count field validation rule(s):\n@blocks", [
          '@count' => $count,
          '@blocks' => implode("\n", $blocks),
        ]),
        ['rule_count' => $count],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
