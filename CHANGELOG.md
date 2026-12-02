# Changelog

Todos los cambios notables de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
y este proyecto adhiere a [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.14] - 2026-12-02

### Refactoring & Deuda KISS (Ciclo 3)
- **Eliminación Total de Deuda PHP KISS/SOLID/DRY:** Descomposición modular de métodos complejos y extracción de helpers cohesivos en 25 archivos PHP del plugin (`classes/admin/license_setting.php`, `classes/license_manager.php`, `lib.php`, casos de uso en `classes/application/`, endpoints en `classes/external/` y repositorios en `classes/repository/`), cerrando el backlog arquitectónico PHP (`97 -> 53 -> 0` en código PHP).
- **Timer Policy CLI:** Encapsulación de esperas en `scripts/timer_policy.js` consumida por `scripts/deploy_subcourseenrol.js` y `scripts/sync-moodle-plugins.js` (`0` hallazgos en `scripts/`).
- **Release & Upgrade:** Bump de versión a `2026120201` (`1.3.14`) y verificación integral con PHPUnit (`122` tests, `921` assertions) y Copilot Gate `APPROVED`.

## [1.3.13] - 2026-12-02

### Refactoring & Arquitectura (Ciclo 2)
- **SOLID & Desacoplamiento (`b0ea4a3`):** Reducción de deuda arquitectónica (`SOLID: 3->0`, `DRY: 12->0`) con extracción de `classes/output/feedback_notification_formatter.php` desde `feedback_notification_service.php` y limpieza de duplicación SQL.
- **Descomposición de Hotspots (KISS):** Refactorización modular de métodos extensos en `course_backups`, `learning_paths`, `cohort_repository`, `competency_crud_repository`, `competency_framework_repository`, `competency_review_repository`, `course_enrolment_repository`, `rubric_repository` y `user_repository`, además de ajustes de cobertura en `privacy_provider_test.php`.
- **Upgrade & Servicios Web:** Bump de versión del plugin a `2026120200` (`1.3.13`) para forzar la recarga de definiciones `db/services.php` durante el upgrade en Moodle.

## [1.3.12] - 2026-12-01

### Estabilización Pre-Release (Ciclo 1)
- **Gardening & Timer Policy:** Centralización de temporizadores en `src/utils/timerPolicy.js` (`scheduleTimeout`, `createDebounce`, `createAbortTimeout`) y eliminación de `setTimeout` arbitrarios en `Dialog`, `Toast`, `FilterBar`, `SelectorModal` y `AuthContext`.
- **UX & Accesibilidad WCAG 2.2:** Remediación de controles interactivos no semánticos (`<div onClick>` a `<button>` / `<dialog>` nativos con `aria-label`) y vinculación de `aria-describedby` en botones `disabled` de `DataTable`, `FeedbackFab`, `FeedbackModal` y `FeedbackReportsView`.
- **Resiliencia HTTP (Fault Isolation):** Timeouts explícitos con `AbortController` / `createAbortTimeout` en `src/services/moodle-api.js` y `src/services/auth.js`, además de `xhr.timeout` y `ontimeout` en `uploadCourseBackup` (`src/services/api/courses-api.js`).
- **Moodle PHP 8.3 & Privacy API:** Tipado estricto en `db/upgrade.php`, atributos `#[\Override]` en `classes/privacy/provider.php`, escape seguro con `$DB->sql_like_escape` en `learning_path_repository.php`, declaración explícita de capabilities en `db/services.php` / `permissions.php`, aserciones conductuales y migración `#[CoversClass]` para PHPUnit 11.
- **Paridad Documental & CI:** Sincronización de versión `1.3.12` (`2026111602`) en `README.md` y `plugin/management_console/README.md`, incorporación de este `CHANGELOG.md` y gate estático UX/A11y en `.github/workflows/ci.yml`.

### Commits desde `v1.3.9` (`git log v1.3.9..HEAD`)
- 84b051c fix(help): map learning paths and support feedback helpers with route parity tests (2026-12-01)
- 2c0c99b fix(deploy): parse unquoted numeric plugin release in version.php (2026-12-01)
- 788ed66 feat(deploy): support extra_github_plugins in headless deploy workflow (2026-12-01)
- d157a07 feat(deploy): add academiafertil target environment (2026-12-01)
- ef39569 docs(deploy): document github actions headless deploy and environments (2026-12-01)
- 91eafbe ci(deploy): add headless moodle deploy workflow and skill (2026-12-01)
- 0ffd3fa feat(plugin/management_console): add batch-preloading of course user grades for improved performance and accuracy in activity grade resolution (2026-11-17)
- 63978ba fix(tool_management_console): bump version to 1.3.12 (2026-11-17)
- 3ec96c3 feat(src/views/CourseUserDetailView.jsx): add activity sorting and CSV export functionality (2026-11-17)
- d053caf refactor(plugin/management_console): refactor course enrolments and activities data structure (2026-11-17)
- fd4d801 feat(src/components/Header.jsx, src/services/auth.js): add tests and functionality for embedded mode navigation in Header component (2026-11-17)
- 93bc304 feat(src/components/DataTable.jsx): add client-side pagination and sort options (2026-11-17)

## [1.3.9] - 2026-11-11

### Added / Fixed
- aaa1ae7 feat(management_console): implement Privacy API, fix user update compatibility and bump version to 1.3.9 (2026-11-11)
