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
 * Plugin implementation of the Describe Rule Type tool.
 */
#[Tool(
  id: 'field_validation_tools_describe_rule_type',
  label: new TranslatableMarkup('Describe Rule Type'),
  description: new TranslatableMarkup('Shows the settings of one field validation rule type (e.g. Length: min, max, maxMessage), with an example. Call it before field_validation_tools_add_rule to know which settings to pass.'),
  operation: ToolOperation::Explain,
  destructive: FALSE,
  input_definitions: [
    'rule_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule type'),
      description: new TranslatableMarkup('Rule type id or name, e.g. "length_constraint_rule" or "Length".'),
      required: TRUE,
    ),
  ],
  output_definitions: [
    'rule_type' => new OutputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule type'),
      description: new TranslatableMarkup('The rule type id to pass to field_validation_tools_add_rule.'),
    ),
  ],
  permission: 'administer field validation rule set',
)]
final class DescribeRuleTypeTool extends ToolBase {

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
      $type = $this->helper->findRuleType((string) $values['rule_type']);
      $types = $this->helper->ruleTypes();
      $lines = [sprintf('%s (%s): %s.', $types[$type]['label'], $type, $types[$type]['summary'])];
      $settings = $this->helper->settingsOf($type);
      $message_keys = $this->helper->messageKeys($type);
      $lines[] = array_diff_key($settings, array_flip($message_keys)) ? 'Settings:' : 'Settings: none besides the error message.';
      foreach (array_diff_key($settings, array_flip($message_keys)) as $name => $setting) {
        $lines[] = sprintf('- %s: %s.', $name, $this->helper->settingHelp($name, $setting))
          . ($setting['default'] !== NULL && $setting['default'] !== '' && $setting['default'] !== [] ? ' Default: ' . json_encode($setting['default']) . '.' : '');
      }
      $example = $this->helper->example($type);
      $lines[] = 'Example: field_validation_tools_add_rule with rule_type "' . $type . '"' . ($example ? ' and settings ' . json_encode($example, JSON_UNESCAPED_SLASHES) : ' and no settings') . '.';
      if ($message_keys) {
        $lines[] = sprintf('Custom error text: pass it as the "message" input of field_validation_tools_add_rule; it fills the message settings %s.', implode(', ', $message_keys));
      }
      $lines[] = 'Any rule can also be limited to roles (roles) and to a condition on another field of the entity (condition_field, condition_operator: ' . implode(', ', FieldValidationToolsHelper::OPERATORS) . ', condition_value).';
      return ExecutableResult::success(
        new TranslatableMarkup('@text', ['@text' => implode("\n", $lines)]),
        ['rule_type' => $type],
      );
    }
    catch (\Exception $e) {
      return ExecutableResult::failure(
        new TranslatableMarkup('Failed: @message', ['@message' => $e->getMessage()]),
      );
    }
  }

}
