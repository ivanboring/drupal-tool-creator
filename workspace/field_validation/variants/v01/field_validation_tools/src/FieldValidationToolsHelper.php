<?php

declare(strict_types=1);

namespace Drupal\field_validation_tools;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field_validation\ConstraintFieldValidationRuleBase;
use Drupal\field_validation\FieldValidationRuleSetInterface;

/**
 * Lookups and formatting shared by the field validation tools.
 *
 * Every lookup accepts what a user would type (a label, any case) as well as
 * the machine name, and fails with an exception whose message lists the valid
 * values, so an agent can correct itself.
 */
final class FieldValidationToolsHelper {

  /**
   * Rule types the tools never offer: they execute PHP code or expressions.
   */
  public const BLOCKED_TYPES = [
    'callback_constraint_rule' => 'it calls an arbitrary PHP method',
    'expression_constraint_rule' => 'it evaluates expression-language code',
  ];

  /**
   * The condition operators a rule can use.
   */
  public const OPERATORS = [
    'equals',
    'not_equals',
    'greater_than',
    'less_than',
    'greater_or_equal',
    'less_or_equal',
    'empty',
    'not_empty',
  ];

  /**
   * One line per rule type: what a value must be to pass.
   */
  private const SUMMARIES = [
    'length_constraint_rule' => 'text length (number of characters) between min and/or max',
    'regex_constraint_rule' => 'text must match (or, with match false, must not match) a regular expression',
    'range_constraint_rule' => 'number between min and/or max',
    'unique_field_constraint_rule' => 'value must not be used by another entity of the same type (no duplicates)',
    'not_blank_constraint_rule' => 'value is required (not empty)',
    'blank_constraint_rule' => 'value must be empty',
    'email_constraint_rule' => 'valid email address',
    'count_constraint_rule' => 'number of values in a multi-value field between min and/or max',
    'equal_to_constraint_rule' => 'value must equal a given value',
    'not_equal_to_constraint_rule' => 'value must not equal a given value',
    'identical_to_constraint_rule' => 'value must be identical (same type) to a given value',
    'not_identical_to_constraint_rule' => 'value must not be identical to a given value',
    'greater_than_constraint_rule' => 'number greater than a given value',
    'greater_than_or_equal_constraint_rule' => 'number greater than or equal to a given value',
    'less_than_constraint_rule' => 'number less than a given value',
    'less_than_or_equal_constraint_rule' => 'number less than or equal to a given value',
    'positive_constraint_rule' => 'number greater than 0',
    'positive_or_zero_constraint_rule' => 'number 0 or greater',
    'negative_constraint_rule' => 'number less than 0',
    'negative_or_zero_constraint_rule' => 'number 0 or less',
    'divisible_by_constraint_rule' => 'number divisible by a given value',
    'not_null_constraint_rule' => 'value must not be null',
    'null_constraint_rule' => 'value must be null',
    'true_constraint_rule' => 'value must be true (e.g. a checked checkbox)',
    'false_constraint_rule' => 'value must be false',
    'date_constraint_rule' => 'date in YYYY-MM-DD format',
    'date_time_constraint_rule' => 'date and time in a given format',
    'time_constraint_rule' => 'time in HH:MM:SS format',
    'json_constraint_rule' => 'valid JSON',
    'uuid_constraint_rule' => 'valid UUID',
    'ulid_constraint_rule' => 'valid ULID',
    'hostname_constraint_rule' => 'valid host name (e.g. example.com)',
    'ip_constraint_rule' => 'valid IP address',
    'cidr_constraint_rule' => 'valid CIDR network (e.g. 192.168.0.0/24)',
    'country_constraint_rule' => 'valid country code (e.g. SE)',
    'language_constraint_rule' => 'valid language code (e.g. sv)',
    'locale_constraint_rule' => 'valid locale (e.g. sv_SE)',
    'currency_constraint_rule' => 'valid currency code (e.g. EUR)',
    'iban_constraint_rule' => 'valid IBAN bank account number',
    'bic_constraint_rule' => 'valid BIC/SWIFT bank code',
    'card_scheme_constraint_rule' => 'valid credit card number of given schemes',
    'luhn_constraint_rule' => 'number passing the Luhn checksum (card numbers)',
    'isbn_constraint_rule' => 'valid ISBN (book number)',
    'issn_constraint_rule' => 'valid ISSN (serial number)',
    'isin_constraint_rule' => 'valid ISIN (securities number)',
    'css_color_constraint_rule' => 'valid CSS color (e.g. #ff0000)',
  ];

  /**
   * Example settings for the types whose settings are not obvious.
   */
  private const EXAMPLES = [
    'length_constraint_rule' => ['max' => 60],
    'regex_constraint_rule' => ['pattern' => '/^[A-Z]{3}-\d{4}$/'],
    'range_constraint_rule' => ['min' => 1, 'max' => 500],
    'count_constraint_rule' => ['max' => 3],
    'divisible_by_constraint_rule' => ['value' => 5],
  ];

  /**
   * What each setting means, by setting name.
   */
  private const SETTING_HELP = [
    'min' => 'the minimum (characters for Length, value for Range, items for Count)',
    'max' => 'the maximum (characters for Length, value for Range, items for Count)',
    'pattern' => 'a PCRE regular expression WITH delimiters, e.g. "/^[a-z]+$/"; anchor it with ^ and $ to match the whole value',
    'match' => 'true (default): the value must match the pattern; false: the value must NOT match it (to forbid a word, use pattern "/word/" with match false)',
    'value' => 'the value to compare with',
    'alpha3' => 'true to require three-letter codes',
    'version' => 'IP version: 4, 6 or all',
    'format' => 'the date format, e.g. Y-m-d H:i:s',
    'type' => 'isbn10, isbn13, or empty for both',
    'caseSensitive' => 'true to require upper-case letters',
    'requireHyphen' => 'true to require the hyphen',
    'schemes' => 'list of card schemes, e.g. ["VISA", "MASTERCARD"]',
    'formats' => 'list of CSS color formats, e.g. ["hex_long"]',
  ];

  /**
   * Settings of which at least one must be set, per rule type.
   */
  private const REQUIRED_ANY = [
    'length_constraint_rule' => ['min', 'max'],
    'range_constraint_rule' => ['min', 'max'],
    'count_constraint_rule' => ['min', 'max'],
    'regex_constraint_rule' => ['pattern'],
    'equal_to_constraint_rule' => ['value'],
    'not_equal_to_constraint_rule' => ['value'],
    'identical_to_constraint_rule' => ['value'],
    'not_identical_to_constraint_rule' => ['value'],
    'greater_than_constraint_rule' => ['value'],
    'greater_than_or_equal_constraint_rule' => ['value'],
    'less_than_constraint_rule' => ['value'],
    'less_than_or_equal_constraint_rule' => ['value'],
    'divisible_by_constraint_rule' => ['value'],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly PluginManagerInterface $ruleManager,
    private readonly TypedConfigManagerInterface $typedConfig,
    private readonly PluginManagerInterface $constraintManager,
  ) {}

  /**
   * The rule types the tools offer, keyed by id: label and summary.
   *
   * @return array<string, array{label: string, summary: string}>
   *   The rule types, sorted by label.
   */
  public function ruleTypes(): array {
    $types = [];
    foreach ($this->ruleManager->getDefinitions() as $id => $definition) {
      if (isset(self::BLOCKED_TYPES[$id])) {
        continue;
      }
      $types[$id] = [
        'label' => $this->typeLabel($id),
        'summary' => self::SUMMARIES[$id] ?? rtrim((string) ($definition['description'] ?? ''), '.'),
      ];
    }
    uasort($types, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));
    return $types;
  }

  /**
   * A rule type's short label: "Length", "Unique field", "NotBlank".
   */
  public function typeLabel(string $id): string {
    $definition = $this->ruleManager->getDefinition($id, FALSE);
    $label = (string) ($definition['label'] ?? $id);
    return trim(preg_replace('/\s*constraint$/i', '', $label));
  }

  /**
   * Resolves a rule type from its id, label or a close spelling.
   *
   * @throws \InvalidArgumentException
   *   When the type is unknown or not offered.
   */
  public function findRuleType(string $ref): string {
    $key = $this->squash(preg_replace('/(_constraint)?(_rule)?$|\s*(constraint|rule)\s*$/i', '', trim($ref)));
    $all = array_keys($this->ruleManager->getDefinitions());
    foreach ($all as $id) {
      $candidates = [$id, preg_replace('/_constraint_rule$/', '', $id), $this->typeLabel($id)];
      foreach ($candidates as $candidate) {
        if ($this->squash($candidate) === $key) {
          if (isset(self::BLOCKED_TYPES[$id])) {
            throw new \InvalidArgumentException(sprintf(
              'The %s rule type cannot be added with these tools because %s. Only a trusted administrator can set it up, in the Field validation admin screens. Tell the user this; do not use another rule type instead.',
              $this->typeLabel($id),
              self::BLOCKED_TYPES[$id],
            ));
          }
          return $id;
        }
      }
    }
    $close = [];
    foreach ($this->ruleTypes() as $id => $type) {
      if (str_contains($this->squash($type['label']), $key) || str_contains($key, $this->squash($type['label']))) {
        $close[] = sprintf('%s (%s)', $type['label'], $id);
      }
    }
    throw new \InvalidArgumentException(sprintf(
      'No rule type "%s".%s Call field_validation_tools_list_rule_types to see them all.',
      $ref,
      $close ? ' Did you mean: ' . implode(', ', $close) . '?' : '',
    ));
  }

  /**
   * The settings of a rule type: name => type, label, default.
   *
   * @return array<string, array{type: string, label: string, default: mixed}>
   *   The settings, without the internal validate_mode.
   */
  public function settingsOf(string $type): array {
    $defaults = $this->ruleManager->createInstance($type)->defaultConfiguration();
    $schema = $this->typedConfig->getDefinition('field_validation.rule.' . $type)['mapping'] ?? [];
    $settings = [];
    foreach ($defaults + $schema as $name => $unused) {
      if ($name === 'validate_mode') {
        continue;
      }
      $settings[$name] = [
        'type' => $schema[$name]['type'] ?? 'string',
        'label' => (string) ($schema[$name]['label'] ?? $name),
        'default' => $defaults[$name] ?? NULL,
      ];
    }
    return $settings;
  }

  /**
   * The settings of a type that hold the text shown when validation fails.
   *
   * @return string[]
   *   Setting names, e.g. ['maxMessage', 'minMessage', 'exactMessage'].
   */
  public function messageKeys(string $type): array {
    return array_values(array_filter(array_keys($this->settingsOf($type)), static fn(string $k): bool => (bool) preg_match('/message$/i', $k)));
  }

  /**
   * Describes a setting for the agent.
   */
  public function settingHelp(string $name, array $setting): string {
    if (isset(self::SETTING_HELP[$name])) {
      return self::SETTING_HELP[$name];
    }
    if (preg_match('/message$/i', $name)) {
      return 'error text shown when the value fails' . ($name === 'message' ? '' : ' (' . $setting['label'] . ')') . '; easier: use the "message" input of field_validation_tools_add_rule/field_validation_tools_update_rule';
    }
    return $setting['label'];
  }

  /**
   * Example settings for a rule type, or NULL when it needs none.
   */
  public function example(string $type): ?array {
    if (isset(self::EXAMPLES[$type])) {
      return self::EXAMPLES[$type];
    }
    return isset(self::REQUIRED_ANY[$type]) ? [self::REQUIRED_ANY[$type][0] => '...'] : NULL;
  }

  /**
   * Builds and checks the rule data for a type.
   *
   * @param string $type
   *   The rule type id.
   * @param mixed $settings
   *   The settings: an array, a JSON object string, or NULL.
   * @param string|null $message
   *   Error text for every message setting of the type, or NULL.
   * @param array $base
   *   The current data, when updating a rule.
   *
   * @return array
   *   The data to store.
   *
   * @throws \InvalidArgumentException
   *   When a setting is unknown, missing or invalid.
   */
  public function buildData(string $type, mixed $settings, ?string $message, array $base = []): array {
    $settings = $this->decodeSettings($settings);
    $known = $this->settingsOf($type);
    $unknown = array_diff(array_keys($settings), array_keys($known), ['validate_mode']);
    if ($unknown) {
      throw new \InvalidArgumentException(sprintf(
        'The %s rule type has no setting %s. Its settings are: %s.',
        $this->typeLabel($type),
        '"' . implode('", "', $unknown) . '"',
        implode(', ', array_keys($known)) ?: 'none (give no settings)',
      ));
    }
    $data = $settings + $base + ['validate_mode' => 'default'];
    foreach ($known as $name => $setting) {
      if (!array_key_exists($name, $data)) {
        $data[$name] = $setting['default'];
      }
    }
    if ($message !== NULL && $message !== '') {
      $keys = $this->messageKeys($type);
      if (!$keys) {
        throw new \InvalidArgumentException(sprintf('The %s rule type has no error message setting; leave "message" out.', $this->typeLabel($type)));
      }
      foreach ($keys as $key) {
        $data[$key] = $message;
      }
    }
    if (isset(self::REQUIRED_ANY[$type])) {
      $set = array_filter(self::REQUIRED_ANY[$type], static fn(string $k): bool => isset($data[$k]) && $data[$k] !== '');
      if (!$set) {
        throw new \InvalidArgumentException(sprintf(
          'The %s rule type needs %s in settings, e.g. %s.',
          $this->typeLabel($type),
          implode(' and/or ', self::REQUIRED_ANY[$type]),
          json_encode($this->example($type), JSON_UNESCAPED_SLASHES),
        ));
      }
    }
    if ($type === 'regex_constraint_rule' && @preg_match((string) $data['pattern'], '') === FALSE) {
      // A bare expression such as ^[A-Z]+$ is what most people type: wrap it.
      $wrapped = '/' . str_replace('/', '\\/', (string) $data['pattern']) . '/';
      if (@preg_match($wrapped, '') !== FALSE) {
        $data['pattern'] = $wrapped;
      }
    }
    if ($type === 'regex_constraint_rule' && @preg_match((string) $data['pattern'], '') === FALSE) {
      throw new \InvalidArgumentException(sprintf(
        'The pattern %s is not a valid PHP regular expression. It needs delimiters, e.g. "/^[A-Z]{3}-\\d{4}$/" (with ^ and $ to match the whole value).',
        json_encode($data['pattern'], JSON_UNESCAPED_SLASHES),
      ));
    }
    $rule = $this->ruleManager->createInstance($type, ['data' => $data]);
    if ($rule instanceof ConstraintFieldValidationRuleBase) {
      try {
        $this->constraintManager->createInstance($rule->getConstraintName(), $rule->getConstraintOptions());
      }
      catch (\Throwable $e) {
        throw new \InvalidArgumentException(sprintf('These settings are not valid for the %s rule type: %s', $this->typeLabel($type), $e->getMessage()));
      }
    }
    return $data;
  }

  /**
   * Accepts settings as an array or a JSON object string.
   */
  private function decodeSettings(mixed $settings): array {
    if ($settings === NULL || $settings === '' || $settings === []) {
      return [];
    }
    if (is_string($settings)) {
      $decoded = json_decode($settings, TRUE);
      if (!is_array($decoded)) {
        throw new \InvalidArgumentException('settings must be an object, e.g. {"max": 60}.');
      }
      $settings = $decoded;
    }
    if (!is_array($settings) || array_is_list($settings)) {
      throw new \InvalidArgumentException('settings must be an object of setting name => value, e.g. {"max": 60}.');
    }
    return $settings;
  }

  /**
   * Resolves a bundle of an entity type from its machine name or label.
   *
   * @throws \InvalidArgumentException
   *   When there is no such bundle.
   */
  public function findBundle(string $entity_type, string $ref): string {
    if (!$this->entityTypeManager->hasDefinition($entity_type)) {
      throw new \InvalidArgumentException(sprintf('No entity type "%s". Use "node" for content.', $entity_type));
    }
    $bundles = $this->bundleInfo->getBundleInfo($entity_type);
    $key = $this->squash($ref);
    foreach ($bundles as $id => $info) {
      foreach ([$id, (string) ($info['label'] ?? '')] as $candidate) {
        $candidate = $this->squash($candidate);
        if ($candidate === $key || $candidate . 's' === $key) {
          return (string) $id;
        }
      }
    }
    throw new \InvalidArgumentException(sprintf('No %s type "%s". Types: %s.', $entity_type === 'node' ? 'content' : $entity_type, $ref, $this->bundleList($entity_type)));
  }

  /**
   * The bundles of an entity type: labels keyed by machine name.
   *
   * @return array<string, string>
   *   The bundle labels.
   */
  public function bundles(string $entity_type): array {
    $out = [];
    foreach ($this->bundleInfo->getBundleInfo($entity_type) as $id => $info) {
      $out[(string) $id] = (string) ($info['label'] ?? $id);
    }
    return $out;
  }

  /**
   * "Article (article), Book (book)" for an entity type.
   */
  public function bundleList(string $entity_type): string {
    $out = [];
    foreach ($this->bundleInfo->getBundleInfo($entity_type) as $id => $info) {
      $out[] = sprintf('%s (%s)', $info['label'] ?? $id, $id);
    }
    return implode(', ', $out);
  }

  /**
   * The fields a rule can target: the label field and configurable fields.
   *
   * @return array<string, string>
   *   Labels keyed by field name.
   */
  public function fields(string $entity_type, string $bundle): array {
    $label_key = $this->entityTypeManager->getDefinition($entity_type)->getKey('label');
    $fields = [];
    foreach ($this->entityFieldManager->getFieldDefinitions($entity_type, $bundle) as $name => $definition) {
      if ($name === $label_key || !$definition->getFieldStorageDefinition()->isBaseField()) {
        $fields[$name] = (string) $definition->getLabel();
      }
    }
    return $fields;
  }

  /**
   * Resolves a field of a bundle from its machine name or label.
   *
   * @throws \InvalidArgumentException
   *   When the bundle has no such field.
   */
  public function findField(string $entity_type, string $bundle, string $ref): string {
    $all = $this->entityFieldManager->getFieldDefinitions($entity_type, $bundle);
    if (isset($all[$ref])) {
      return $ref;
    }
    $key = $this->squash($ref);
    foreach ($this->fields($entity_type, $bundle) as $name => $label) {
      if (in_array($key, [$this->squash($name), $this->squash(preg_replace('/^field_/', '', $name)), $this->squash($label)], TRUE)) {
        return $name;
      }
    }
    throw new \InvalidArgumentException(sprintf('The %s type has no field "%s". Its fields: %s.', $bundle, $ref, $this->fieldList($entity_type, $bundle)));
  }

  /**
   * "Title (title), Subtitle (field_subtitle)" for a bundle.
   */
  public function fieldList(string $entity_type, string $bundle): string {
    $out = [];
    foreach ($this->fields($entity_type, $bundle) as $name => $label) {
      $out[] = sprintf('%s (%s)', $label, $name);
    }
    return implode(', ', $out);
  }

  /**
   * Resolves role ids from ids or labels.
   *
   * @param string[] $refs
   *   Role ids or labels.
   *
   * @return string[]
   *   Role ids.
   *
   * @throws \InvalidArgumentException
   *   When a role does not exist.
   */
  public function findRoles(array $refs): array {
    $roles = $this->entityTypeManager->getStorage('user_role')->loadMultiple();
    $ids = [];
    foreach ($refs as $ref) {
      $key = $this->squash((string) $ref);
      $found = NULL;
      foreach ($roles as $id => $role) {
        if (in_array($key, [$this->squash((string) $id), $this->squash((string) $role->label()), $this->squash((string) $role->label()) . 's'], TRUE)) {
          $found = (string) $id;
          break;
        }
      }
      if ($found === NULL) {
        $list = array_map(static fn($r): string => sprintf('%s (%s)', $r->label(), $r->id()), $roles);
        throw new \InvalidArgumentException(sprintf('No role "%s". Roles: %s.', $ref, implode(', ', $list)));
      }
      $ids[] = $found;
    }
    return array_values(array_unique($ids));
  }

  /**
   * Builds a rule condition from the tool inputs.
   *
   * @return array
   *   The condition, or [] for none.
   *
   * @throws \InvalidArgumentException
   *   When the condition is incomplete.
   */
  public function buildCondition(string $entity_type, string $bundle, ?string $field, ?string $operator, mixed $value): array {
    if (($field === NULL || $field === '') && ($operator === NULL || $operator === '' || $operator === 'none')) {
      return [];
    }
    if ($field === NULL || $field === '' || $operator === NULL || $operator === '' || $operator === 'none') {
      throw new \InvalidArgumentException('A condition needs both condition_field and condition_operator (and condition_value unless the operator is empty or not_empty).');
    }
    if (!in_array($operator, self::OPERATORS, TRUE)) {
      throw new \InvalidArgumentException(sprintf('Unknown condition_operator "%s". Use one of: %s.', $operator, implode(', ', self::OPERATORS)));
    }
    if (is_bool($value)) {
      $value = $value ? '1' : '0';
    }
    return [
      'field' => $this->findField($entity_type, $bundle, $field),
      'operator' => $operator,
      'value' => (string) ($value ?? ''),
    ];
  }

  /**
   * Loads the rule set of a bundle, creating it (unsaved) when asked.
   */
  public function ruleSet(string $entity_type, string $bundle, bool $create = FALSE): ?FieldValidationRuleSetInterface {
    $storage = $this->entityTypeManager->getStorage('field_validation_rule_set');
    $name = $entity_type . '_' . $bundle;
    /** @var \Drupal\field_validation\FieldValidationRuleSetInterface|null $set */
    $set = $storage->load($name);
    if (!$set && $create) {
      $set = $storage->create([
        'name' => $name,
        'label' => "$entity_type $bundle validation",
        'entity_type' => $entity_type,
        'bundle' => $bundle,
      ]);
    }
    return $set;
  }

  /**
   * Every rule set.
   *
   * @return \Drupal\field_validation\FieldValidationRuleSetInterface[]
   *   The rule sets, keyed by id.
   */
  public function ruleSets(): array {
    return $this->entityTypeManager->getStorage('field_validation_rule_set')->loadMultiple();
  }

  /**
   * Finds a rule by id (uuid) or exact title, across every rule set.
   *
   * @return array{0: \Drupal\field_validation\FieldValidationRuleSetInterface, 1: string}
   *   The rule set and the rule's id.
   *
   * @throws \InvalidArgumentException
   *   When no rule or more than one rule matches.
   */
  public function findRule(string $ref): array {
    $ref = trim($ref);
    $matches = [];
    $all = [];
    foreach ($this->ruleSets() as $set) {
      foreach ($set->get('field_validation_rules') ?? [] as $uuid => $rule) {
        $all[] = sprintf('"%s" (%s, id %s)', $rule['title'] ?? '', $set->getAttachedBundle(), $uuid);
        if ($uuid === $ref) {
          return [$set, (string) $uuid];
        }
        if (strcasecmp(trim((string) ($rule['title'] ?? '')), trim($ref, " \"'")) === 0) {
          $matches[] = [$set, (string) $uuid];
        }
      }
    }
    if (count($matches) === 1) {
      return $matches[0];
    }
    if (count($matches) > 1) {
      throw new \InvalidArgumentException(sprintf('More than one rule is titled "%s"; use the rule id. Rules: %s.', $ref, implode('; ', $all)));
    }
    throw new \InvalidArgumentException(sprintf(
      'No rule with id or title "%s". %s',
      $ref,
      $all ? 'Rules: ' . implode('; ', $all) . '.' : 'There are no field validation rules yet.',
    ));
  }

  /**
   * One line describing a stored rule.
   */
  public function describeRule(FieldValidationRuleSetInterface $set, string $uuid, array $rule): string {
    $type = (string) ($rule['id'] ?? '');
    $fields = $this->fields((string) $set->getAttachedEntityType(), (string) $set->getAttachedBundle());
    $field = (string) ($rule['field_name'] ?? '');
    $line = sprintf(
      '"%s" (id %s): %s on %s',
      $rule['title'] ?? '',
      $uuid,
      $this->ruleManager->hasDefinition($type) ? $this->typeLabel($type) : $type,
      isset($fields[$field]) ? sprintf('%s (%s)', $fields[$field], $field) : $field,
    );
    $settings = $this->formatSettings($rule['data'] ?? []);
    if ($settings !== '') {
      $line .= ', ' . $settings;
    }
    $line .= '. Applies to: ' . (!empty($rule['roles']) ? 'roles ' . implode(', ', $rule['roles']) . ' only' : 'all users');
    $condition = $rule['condition'] ?? [];
    if (!empty($condition['field']) && !empty($condition['operator'])) {
      $line .= sprintf('; only when %s %s%s', $condition['field'], $condition['operator'], in_array($condition['operator'], ['empty', 'not_empty'], TRUE) ? '' : ' ' . json_encode((string) ($condition['value'] ?? '')));
    }
    return $line . '.';
  }

  /**
   * "min 1, max 500, maxMessage "..."" from rule data.
   */
  public function formatSettings(array $data): string {
    $out = [];
    $messages = [];
    foreach ($data as $key => $value) {
      if ($key === 'validate_mode' || $value === NULL || $value === '' || $value === []) {
        continue;
      }
      if ($key === 'match' && $value) {
        continue;
      }
      if (preg_match('/message$/i', (string) $key)) {
        $messages[$key] = (string) $value;
        continue;
      }
      $out[] = $key . ' ' . $this->formatValue($value);
    }
    if ($messages && count(array_unique($messages)) === 1) {
      $out[] = 'message "' . reset($messages) . '"';
    }
    else {
      foreach ($messages as $key => $value) {
        $out[] = $key . ' "' . $value . '"';
      }
    }
    return implode(', ', $out);
  }

  /**
   * A setting value as the agent reads it: numbers bare, text in quotes.
   */
  private function formatValue(mixed $value): string {
    return match (TRUE) {
      is_bool($value) => $value ? 'true' : 'false',
      is_numeric($value) => (string) $value,
      is_string($value) => '"' . $value . '"',
      default => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    };
  }

  /**
   * Lower-case with spaces, dashes and underscores removed.
   */
  private function squash(string $value): string {
    return preg_replace('/[\s_\-]+/', '', mb_strtolower(trim($value, " \t\n\"'")));
  }

}
