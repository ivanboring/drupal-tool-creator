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
 * Plugin implementation of the Delete Rule tool.
 */
#[Tool(
  id: 'field_validation_tools_delete_rule',
  label: new TranslatableMarkup('Delete Rule'),
  description: new TranslatableMarkup('Deletes one field validation rule, so its field is no longer checked by it. Find the rule id with field_validation_tools_list_rules; call once per rule.'),
  operation: ToolOperation::Write,
  destructive: TRUE,
  input_definitions: [
    'rule' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule'),
      description: new TranslatableMarkup('Rule id from field_validation_tools_list_rules, or the rule\'s exact title, e.g. "Product code format".'),
      required: TRUE,
    ),
  ],
  output_definitions: [
    'remaining' => new OutputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Remaining'),
      description: new TranslatableMarkup('Number of rules left on the content type.'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class DeleteRuleTool extends ToolBase {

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
      $rules = $set->get('field_validation_rules');
      $deleted = $this->helper->describeRule($set, $uuid, $rules[$uuid]);
      unset($rules[$uuid]);
      $set->set('field_validation_rules', $rules)->save();
      $left = [];
      foreach ($rules as $id => $rule) {
        $left[] = $this->helper->describeRule($set, (string) $id, $rule);
      }
      return ExecutableResult::success(
        new TranslatableMarkup('Deleted rule @deleted @left', [
          '@deleted' => $deleted,
          '@left' => $left
            ? sprintf('Rules left on %s: %s', $set->getAttachedBundle(), implode(' ', $left))
            : sprintf('%s has no validation rules left.', $set->getAttachedBundle()),
        ]),
        ['remaining' => count($rules)],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
