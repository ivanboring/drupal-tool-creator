<?php

declare(strict_types=1);

namespace Drupal\field_validation_tools\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_validation_tools\FieldValidationToolsHelper;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\OutputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the List Rule Types tool.
 */
#[Tool(
  id: 'field_validation_tools_list_rule_types',
  label: new TranslatableMarkup('List Rule Types'),
  description: new TranslatableMarkup('Lists every field validation rule type that can be added, with what each one checks (Length, Regex, Range, Email, Unique field, NotBlank, ...). Use it to pick the rule type for a request; then field_validation_tools_describe_rule_type shows its settings.'),
  operation: ToolOperation::Explain,
  destructive: FALSE,
  input_definitions: [],
  output_definitions: [
    'count' => new OutputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Count'),
      description: new TranslatableMarkup('Number of rule types listed.'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class ListRuleTypesTool extends ToolBase {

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
      $types = $this->helper->ruleTypes();
      $lines = [];
      foreach ($types as $id => $type) {
        $lines[] = sprintf('- %s (%s): %s', $type['label'], $id, $type['summary']);
      }
      return ExecutableResult::success(
        new TranslatableMarkup("@count rule types. Pass the id in parentheses as rule_type; field_validation_tools_describe_rule_type shows a type's settings.\n@lines", [
          '@count' => count($types),
          '@lines' => implode("\n", $lines),
        ]),
        ['count' => count($types)],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
