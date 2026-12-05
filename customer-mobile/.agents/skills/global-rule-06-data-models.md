---
name: global-rule-06-data-models
description: Load when creating or editing any data model (requests/responses/entities) in this repo — applies Global Rule 06: plain Dart models, hand-written fromJson/toJson via ParseUtils, no code generation.
---

# Skill: Global Rule 06 — Data Models

Source: `.agents/rules/00_global_rules.md` §6.

## The Rule

- Plain Dart classes only — **no json_serializable, no Freezed, no build_runner**.
- Hand-write `factory X.fromJson(Map<String, dynamic> json)` and `Map<String, dynamic> toJson()`.
- In `fromJson` use **`ParseUtils`** (`lib/core/utils/parse_utils.dart`):
  `ParseUtils.ensureInt(json['id'])`, `ParseUtils.ensureString(json['name'])` — never raw
  `as int` / `as String` casts (crash-prone on null/mistyped fields).
- One model class per file under `data/model/requests/` or `data/model/responses/`.
- Request models carry the whole request between Cubit → Repo → DataSource — no parameter lists.
- Never unwrap the API envelope in a data source — always wrap with `GenericResponse<T>`
  (see `global-rule-09-networking`).

## How to Apply

```dart
class ProductModel {
  final int id;
  final String name;
  final double price;

  const ProductModel({required this.id, required this.name, required this.price});

  factory ProductModel.fromJson(Map<String, dynamic> json) => ProductModel(
        id: ParseUtils.ensureInt(json['id']),
        name: ParseUtils.ensureString(json['name']),
        price: ParseUtils.ensureDouble(json['price']),
      );

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'price': price};
}
```

## Focus Checklist

### Productivity
- Model shape mirrors the API `data` object 1:1 — one file, one class, no inheritance games.

### Code Quality
- `ParseUtils` everywhere → no `null check` litter; every field has an explicit fallback.

### Scalability
- New endpoint = new request/response model + parser — existing models untouched.

### Debug
- A crash in parsing points at exactly one `fromJson` — and `ParseUtils.ensure*` already
  absorbs the field-level surprises (null, wrong type, missing key).