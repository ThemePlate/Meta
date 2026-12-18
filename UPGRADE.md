# Upgrade guide

## From 2.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later.
- WordPress 6.5 or later.
- `themeplate/core` `^3`.
- For maintainers only (require-dev): `themeplate/tester` `^3`.

### Behaviour changes

#### Zero and false values are saved

- Affects: sites with post, term, user or menu meta fields that can hold `0`, and code that
  reads those values.
- If not migrated: nothing fails. Saving `0` in a field now stores it, as the string `'0'`
  for a scalar field, instead of skipping the save or deleting the saved value. A saved `0`
  shows in its field instead of the field's default, so saving the form again keeps it.
  Repeatable fields, multiple-value fields and groups keep their direct `0` entries instead
  of dropping them, and a group keeps a direct `false` entry with its type. Submitting a
  blank value (`''` or an empty list) for a field that holds a saved `0` deletes it;
  before, that `0` could not be cleared. A scalar `false` submitted from code for a
  non-repeatable field is stored as an empty string and shows the field's default. Fields
  missing from the submission are still left alone. Values that earlier saves deleted or
  replaced with defaults are not restored.

  Zeros nested deeper, such as inside the rows of a repeatable group, and how a select
  shows a stored zero, follow Core: see
  [Core's upgrade guide](https://github.com/ThemePlate/Core/blob/v3.0.0/UPGRADE.md#zero-and-false-values-are-saved).
- Migrate: no code change.
- Also in: v2.7.0

#### Term meta saves under the term ID

- Affects: sites with term meta boxes whose terms have a term_taxonomy_id that differs
  from their term_id.
- If not migrated: nothing fails. The `edit_term` capability check and every new save use
  the term_id. Values that earlier saves wrote under a term_taxonomy_id stay where they
  are and are not moved. The box reads by term_id, so those values do not show in the
  intended term's box.
- Migrate: no code change. Moving the old values is a site-specific decision.
- Also in: v2.7.1
