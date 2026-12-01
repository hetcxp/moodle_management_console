---
name: moodle-headless-deploy
description: Orquesta la auditoría de versiones y el despliegue controlado de plugins Moodle sobre instancias remotas priorizando GitHub Actions (gh CLI) y manteniendo run_deploy.mjs como fallback local.
---

# Moodle Headless Deploy

## Cuándo activar la skill
- Al auditar paridad de versiones de plugins Moodle entre `./plugin/` y una o más instancias remotas (`check-only`).
- Al empaquetar y desplegar `tool_management_console` (u otro plugin filtrado con `plugin`) hacia entornos Moodle específicos o masivos (`all`).
- Al monitorear ejecuciones remotas en GitHub Actions o recuperar logs/capturas de fallos vía `gh` CLI.

## Reglas de seguridad y eficiencia
1. **Confidencialidad `.env.*`:** NUNCA leer, imprimir ni inspeccionar archivos `.env.*`. En CI las credenciales provienen exclusivamente de GitHub Environment Secrets (`MOODLE_USER`, `MOODLE_PASS`, opcional `MOODLE_URL`); en fallback local `scripts/sync-moodle-plugins.js` las resuelve en memoria vía `scripts/env-helper.js`.
2. **Preflight obligatorio (`check-only`):** Ejecutar siempre `mode=check-only` antes de desplegar cambios en producción para verificar conectividad, credenciales y drift real sin subir ZIPs.
3. **Confirmación de alcance:** Nunca ejecutar `targets=all` ni `force=true` sin confirmación explícita del alcance.
4. **Cero carga en Mac local (Vía Principal):** Priorizar siempre el workflow `.github/workflows/moodle-headless-deploy.yml` para ejecutar `npm run build:moodle` y Puppeteer headless en runners `ubuntu-latest` (`max-parallel: 4`, `cancel-in-progress: false`).

## Vía Principal: GitHub Actions via `gh` CLI (0% carga en Mac)

### 1. Configuración única de secretos por Environment
Configurar una única vez `MOODLE_USER` y `MOODLE_PASS` en cada GitHub Environment (`lts`, `viasano`, `mopcuy`, `cristalcash`, `byg`, `goacademy`, `muller`, `musk`, `rasacademy`, `inspiringacademy`, `academiafertil`). Opcionalmente definir `MOODLE_URL` si difiere de la URL por defecto del target:
```bash
gh secret set MOODLE_USER --env lts
gh secret set MOODLE_PASS --env lts
# Opcional:
# gh secret set MOODLE_URL --env lts
```

### 2. Disparar auditoría (`check-only`) o despliegue (`deploy`)
Auditoría sin mutar instancias remotas:
```bash
gh workflow run moodle-headless-deploy.yml \
  -f targets=viasano,lts \
  -f mode=check-only
```
Despliegue controlado (con build único en job `prepare` y workers por matriz):
```bash
gh workflow run moodle-headless-deploy.yml \
  -f targets=viasano,lts \
  -f mode=deploy
```
Despliegue masivo (previa confirmación explícita) o filtrado por plugin / force / skip_build:
```bash
gh workflow run moodle-headless-deploy.yml \
  -f targets=all \
  -f mode=deploy \
  -f plugin=management_console \
  -f force=false \
  -f skip_build=false
```
Despliegue ordenado de plugins externos desde GitHub (`extra_github_plugins` en formato `owner/repo@ref:dirname` separados por coma, respetando el orden de instalación cuando `plugin` está vacío):
```bash
gh workflow run moodle-headless-deploy.yml \
  -f targets=lts \
  -f mode=deploy \
  -f skip_build=true \
  -f extra_github_plugins="owner/moodle-mod_subcourse@main:subcourse,owner/moodle-local_subcourseenrol@main:subcourseenrol"
```

### 3. Monitorear y descargar logs/capturas solo de fallos
Obtener el último run y observar su progreso en tiempo real:
```bash
RUN_ID=$(gh run list --workflow=moodle-headless-deploy.yml --limit 1 --json databaseId --jq '.[0].databaseId')
gh run watch "$RUN_ID"
```
Si algún target falló, inspeccionar logs fallidos y descargar únicamente el artefacto del target afectado (`deploy-logs-<target>`):
```bash
gh run view "$RUN_ID" --log-failed
gh run download "$RUN_ID" -n deploy-logs-<target> -D scratch/ci-logs/<target>
```

---

## Fallback Local: `./scripts/run_deploy.mjs` (`--concurrency 1`)
Usar únicamente cuando no se disponga de CI o se requiera depuración local (`--headed`). Limitar estrictamente a `--concurrency 1` para no saturar RAM/Chrome en la Mac local.

### 1. Listar targets
```bash
node .agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs --list-targets
```

### 2. Auditoría local (`--check-only`)
```bash
node .agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs --targets viasano,lts --check-only --concurrency 1
```

### 3. Despliegue local y recuperación quirúrgica
```bash
node .agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs --targets viasano,lts --with-build --concurrency 1
```
Reintentar solo los fallidos registrados en `scratch/skill_deploy_last_report.json`:
```bash
node .agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs --retry-failed --concurrency 1
```

## Referencia rápida de flags (`./scripts/run_deploy.mjs`)
| Flag | Efecto |
| :--- | :--- |
| `--list-targets` | Muestra alias, URL y `.env` asociado y sale (`exit 0`). |
| `--targets <a,b,c>` | Filtra targets específicos por alias o URL. |
| `--all` | Selecciona todos los targets configurados. |
| `--retry-failed` | Lee `scratch/skill_deploy_last_report.json` y reintenta solo los fallidos. |
| `--check-only` | Modo auditoría (dry-run); no empaqueta ni sube ZIP. |
| `--force` | Pasa `--force` a `sync-moodle-plugins.js` (reinstala aunque coincida versión). |
| `--plugin <name>` | Filtra despliegue/auditoría a un único plugin en `./plugin/`. |
| `--concurrency <n>` | Workers paralelos (usar `1` en fallback local; máx seguro `3`). |
| `--unsafe-concurrency` | Permite `--concurrency > 3`. |
| `--with-build` | Ejecuta `npm run build:moodle` una vez antes del pool (default: `SKIP_BUILD=1`). |
| `--headed` | Ejecuta con `HEADLESS=false` (usar con `--concurrency 1`). |
| `--help` | Muestra ayuda CLI concisa. |

## Nota de compatibilidad futura
Tanto `.github/workflows/moodle-headless-deploy.yml` como `run_deploy.mjs` desacoplan la orquestación del motor de automatización web. Si `scripts/sync-moodle-plugins.js` migra de `puppeteer-core` a Playwright u otra API CLI/WS de Moodle manteniendo los flags `--url`, `--check-only`, `--confirm-target`, `--force`, `--plugin` y las variables `SKIP_BUILD`, `CONFIRM_TARGET`, `HEADLESS`, el flujo de la skill permanece intacto.
