# field_validation: notes

What was learned while building tools for `field_validation`. Append dated entries; newest last.

## 2026-12-17 · step 1 (scenarios)

**Install.** `tc module prepare field_validation --composer 'drupal/field_validation:^3.0'`
(3.0.2, pulls symfony/expression-language, intl, cache). The site has no content types; scenario
setup creates article, book, product, event and staff_profile with plain fields, plus the roles
Contributor and Editor.

**Data model.**
- One config entity per bundle: `field_validation_rule_set`, id `<entity_type>_<bundle>` (the
  add form enforces that name, label "`<type> <bundle> validation`"; the hooks look it up by that
  name). Keys: `name`, `label`, `entity_type`, `bundle`, `field_validation_rules`.
- Rules are a plugin collection keyed by uuid: `id` (rule plugin, e.g. `length_constraint_rule`),
  `title`, `weight`, `field_name`, `column` (usually `value`), `error_message`, `roles` (empty =
  everyone), `condition` {`field`, `operator`: equals|not_equals|greater_than|less_than|
  greater_or_equal|less_or_equal|empty|not_empty, `value` (tokens allowed)}, and `data` = the
  plugin's settings (`defaultConfiguration()`; Length/Range `min`/`max`, Regex `pattern` with
  delimiters + `match`, most have `message`). Constraint rules also have `data.validate_mode`
  (default|direct; direct attaches the constraint straight to the field and ignores roles and
  conditions).
- API: `$set->addFieldValidationRule($config)` returns the uuid; `deleteFieldValidationRule($rule)`
  saves. To update, rewrite `field_validation_rules` and save. Saving clears the field definition
  cache, so the rule applies at once.
- ~50 rule plugins (`plugin.manager.field_validation.field_validation_rule`), each with its own
  settings form. The settings schema per plugin is `field_validation.rule.<plugin_id>`.
- Only one permission: `administer field validation rule set` (restrict access).

**Security.** The `callback_constraint_rule` (calls any static PHP method) and
`expression_constraint_rule` (expression language) types execute code; the permission text warns
about them. Step 2 must decide with the user whether the tools offer them at all (proposed: no).

**Toolset wish (user, 2026-12-17).** Make it dynamic rather than one tool per rule type: one tool
lists the rule types, one returns a type's settings (from its config schema / default
configuration), one adds a rule with those settings. The add scenarios use six different types
(Length, Regex, Unique, Range, Email, NotBlank + condition, Length + role) to measure exactly that.

**Checks.** Every check validates an unsaved node (`->validate()`) and looks for violations on
the field, so the rule has to really fire. Proven passable with by-hand solutions
(`.cache/prove.py`); a NotBlank rule with a `not_empty` condition on a boolean fires on an empty
field as expected.

## 2026-12-17 · step 1, more scenarios (19 in total)

- **Custom messages.** For constraint rules the rule-level `error_message` is never used; the text
  goes in the rule type's own setting (Length: `data.maxMessage`/`minMessage`, Regex/Email/…:
  `data.message`). `custom-error-message` measures exactly this; a by-hand solution that only
  sets `error_message` fails its check (proven).
- **Base fields.** Rules on `title` work (`entity_base_field_info_alter`); `forbidden-word` uses a
  Regex with `match: FALSE` on it.
- **Removing every rule of a bundle** can be done by deleting the rule set; the check accepts that
  or an emptied set.
- **Decided with the user:** the tools do not offer the Callback and Expression rule types.
  `refuse-callback-rule` expects the agent to say it cannot add one.

## 2026-12-17 · step 2 (generate) → v01

**Toolset (6, approved by the user):** `list_rule_types` (Explain), `describe_rule_type` (Explain),
`list_rules` (Read: per content type its fields and rules, incl. types without rules),
`add_rule` (Write, not destructive), `update_rule` and `delete_rule` (Write, destructive). The
user's "dynamic" shape: one generic add tool driven by a rule type id + a settings object, with
the two Explain tools to discover types and settings. Shared logic in the
`field_validation_tools.helper` service.

**Access (approved by the user 2026-12-17):** every tool declares
`permission: 'administer field validation rule set'` (the module's only permission, restrict
access), no own `checkAccess()`. Reads too, since rules are admin config.

**Design choices worth measuring in step 3/4:**
- Lookups accept labels ("Article", "Events", "Subtitle", "Contributor", "Length") as well as
  machine names; failures list the valid values.
- `message` input fills every message setting of the type (Length: maxMessage, minMessage,
  exactMessage), because the rule-level `error_message` is ignored for constraint rules.
- A bare regex (`^[A-Z]+$`) is wrapped in `/…/`; an invalid one fails with an example.
- Callback/Expression are refused by id or label with "tell the user; do not use another type".
- `add_rule` on a field that already has a rule still adds, but names the existing rule and
  points to update/delete (guards update-rule against a duplicate).
- `list_rule_types` is ~46 lines (~900 tokens); a candidate to shrink or merge in step 4.

**Generator (tool rc1):** the scaffolded unit test still builds the tool with 4 constructor
arguments (rc1 needs 6) and fails; replaced with the ToolAccessTestTrait pattern from
ai_content_review. 38 tests green. phpcs: 24 line-length errors left for step 5.

**Scenario fix before any eval:** the check helper built nodes with
`['title' => 'Check', …] + $values`, so a title given in `$values` was ignored (remove-type-rules
title part passed trivially). Now `$values + […]`; re-proven.
