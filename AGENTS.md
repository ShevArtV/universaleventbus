# UniversalEventBus (MODX 2)

Код — `core/components/universaleventbus`, `assets/components/universaleventbus`; сборка —
`modxbuilder/universaleventbus/build`. Настройки и события плагина — статические списки в
`build/data`; событие плагина добавляется и туда, и в `switch` плагина.

Тесты JS: `node --test tests/js/*.mjs`.

## Спецификации: OpenSpec

Поведение описано в `openspec/specs/<capability>/spec.md`. Смена поведения — change в
`openspec/changes/<id>/` (proposal, tasks, дельты), перед мержем `openspec archive <id> --yes`.
Исправление, возвращающее описанное поведение, change не требует. Проверка:
`openspec validate --all --strict --no-interactive`.

Репозиторий публичный: в коммитах, changelog и спеках — только нейтральные формулировки.
