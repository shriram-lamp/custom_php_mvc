# Schema Guide

This guide explains how to create new JSON schema files under `database/schemas` for the custom PHP MVC project.

## File naming

Use the pattern:

`NN_entity_name.schema.json`

- `NN` is a sequential numeric prefix for ordering.
- `entity_name` is the module/table identifier.

Example:

`32_shipments.schema.json`

## Top-level structure

Each schema file is a JSON object with these common keys:

- `module`: logical module name
- `table`: database table name
- `caption`: friendly UI label
- `list`: optional list mode (often `dynamic`)
- `fields`: required object of field definitions
- `required`: optional array of required field names
- `tax_integration`: optional tax calculation settings
- `accounts_integration`: optional boolean to enable accounting integration
- `accounts_integration_fields`: optional mapping for account-specific fields
- `accounts_integration_voucher`: optional voucher mapping/settings
- `approval_matrix_integration`: optional approval workflow settings

### Minimal template

```json
{
  "module": "shipments",
  "table": "shipments",
  "caption": "Shipments",
  "list": "dynamic",
  "fields": {
    "id": {
      "type": "int",
      "auto_increment": true,
      "primary": true,
      "caption": "Shipment ID"
    },
    "shipment_no": {
      "type": "varchar",
      "length": 100,
      "caption": "Shipment Number"
    },
    "shipment_date": {
      "type": "date",
      "caption": "Shipment Date"
    },
    "status": {
      "type": "int",
      "default": 1,
      "input": "select",
      "options": [
        { "value": 1, "label": "Active" },
        { "value": 0, "label": "Inactive" }
      ],
      "caption": "Status"
    }
  },
  "required": ["shipment_no", "shipment_date"]
}
```

## Field definition

Each entry under `fields` is a JSON object that describes the database column and UI behavior.

### Common properties

- `type`: data type such as `int`, `varchar`, `string`, `text`, `decimal`, `date`, `timestamp`
- `caption`: UI label for the field
- `length`: maximum length for `varchar` or `string`
- `precision` / `scale`: for `decimal`
- `default`: default column value
- `nullable`: `true` when the column can be null
- `unique`: `true` for unique fields
- `auto_increment`: `true` for primary auto-increment IDs
- `primary`: `true` for the primary key
- `format`: e.g. `email`
- `input`: UI input type such as `select`, `file`, `textarea`, `date`, `switch`
- `options`: array of `{ "value": ..., "label": ... }` objects for selects
- `help`: optional help text shown in forms
- `form`: `false` to hide from forms
- `list`: `false` to hide from list views

### Relation fields

Use relation metadata for lookup fields:

- `relation`: `belongsTo` or `hasMany`
- `model`: related schema/module name
- `option_text`: optional display fields for lookup labels
- `multiple`: `true` for multi-select relations
- `input`: `select`, `checkbox`, etc.
- `quick_create`: `true` to allow quick creation
- `quick_create_label`: label for quick-create action
- `detail_panel`: optional related detail panel configuration

Example:

```json
"vendor_id": {
  "type": "int",
  "relation": "belongsTo",
  "model": "vendors",
  "caption": "Vendor",
  "option_text": "vendor_name,vendor_gst"
}
```

For `hasMany` relations:

```json
"org_id": {
  "type": "text",
  "relation": "hasMany",
  "model": "organisations",
  "caption": "Firms",
  "input": "checkbox",
  "multiple": true
}
```

## Common conventions

- Use `id` as the primary key with `auto_increment` and `primary`.
- Use `status` and `is_deleted` flags consistently.
- Use `created`, `updated`, `createdby`, `updatedby` for audit columns.
- Use `varchar` with `length` for short text fields, `text` for long text.
- Use `relation` and `model` whenever the field references another schema.
- Keep UI metadata inside field definitions.
- Preserve numeric file ordering when adding new schema files.

## Required fields

Put mandatory field names in the top-level `required` array.

Example:

```json
"required": [
  "org_id",
  "company_id",
  "expense_item_id",
  "expense_date"
]
```

## Integration settings

### Tax integration

Used by financial entities with tax calculations.

```json
"tax_integration": {
  "enabled": true,
  "mode": "multiple",
  "taxable_field": "base_amount",
  "total_field": "net_payable",
  "tax_total_field": "tax_total",
  "after_field": "base_amount",
  "scale": 2,
  "percent_scale": 4
}
```

### Accounts integration

For accounting posting.

```json
"accounts_integration": true
```

Map account fields:

```json
"accounts_integration_fields": {
  "account_name": "name",
  "account_type": "Indirect Expenses",
  "account_group_code": "EXP"
}
```

Voucher settings:

```json
"accounts_integration_voucher": {
  "voucher_type": "purchase",
  "date_field": "bill_date",
  "amount_field": "net_payable",
  "party_model": "vendors",
  "party_field": "vendor_id",
  "description_fields": ["bill_no", "reg_no"]
}
```

### Approval workflow

```json
"approval_matrix_integration": {
  "enabled": true,
  "approval_level": 2
}
```

## Practical tips

- Match `module` and `table` names to the entity.
- Use `_id` suffix for foreign keys.
- Use `option_text` only when the lookup list requires a custom display label.
- Hide internal fields from forms/lists with `form: false` and `list: false`.
- Use `default_today` for date fields that should default to today.
- Use `default_from_field` and `default_offset_days` for calculated dates.

## Example full schema

```json
{
  "module": "purchase_orders",
  "table": "purchase_orders",
  "caption": "Purchase Orders",
  "list": "dynamic",
  "fields": {
    "id": {
      "type": "int",
      "auto_increment": true,
      "primary": true,
      "caption": "PO ID"
    },
    "vendor_id": {
      "type": "int",
      "relation": "belongsTo",
      "model": "vendors",
      "caption": "Vendor"
    },
    "order_date": {
      "type": "date",
      "caption": "Order Date",
      "default_today": true
    },
    "due_date": {
      "type": "date",
      "caption": "Due Date",
      "default_from_field": "order_date",
      "default_offset_days": 7
    },
    "total_amount": {
      "type": "decimal",
      "precision": 14,
      "scale": 2,
      "default": 0,
      "caption": "Total Amount"
    },
    "status": {
      "type": "int",
      "default": 1,
      "input": "select",
      "options": [
        { "value": 1, "label": "Active" },
        { "value": 0, "label": "Inactive" }
      ],
      "caption": "Status"
    }
  },
  "required": ["vendor_id", "order_date", "total_amount"]
}
```
