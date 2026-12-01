#!/usr/bin/env node
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const PROJECT_ROOT = path.resolve(__dirname, '../../../..');
const SYNC_SCRIPT_REL = path.join('scripts', 'sync-moodle-plugins.js');
const SYNC_SCRIPT_ABS = path.join(PROJECT_ROOT, SYNC_SCRIPT_REL);
const SCRATCH_DIR = path.join(PROJECT_ROOT, 'scratch');
const LAST_REPORT_REL = path.join('scratch', 'skill_deploy_last_report.json');
const LAST_REPORT_ABS = path.join(PROJECT_ROOT, LAST_REPORT_REL);

const MAX_SAFE_CONCURRENCY = 3;
const DEFAULT_CONCURRENCY = 2;

const TARGETS = [
  { id: 'lts', url: 'https://lts.academyfactory.online', env: '.env.lts' },
  { id: 'viasano', url: 'https://academiaviasano.online', env: '.env.viasano' },
  { id: 'mopcuy', url: 'https://mopcuy.academyfactory.online', env: '.env.mopcuy' },
  { id: 'cristalcash', url: 'https://cristalcash.academyfactory.online', env: '.env.cristalcash' },
  { id: 'byg', url: 'https://academiabyg.online', env: '.env.byg' },
  { id: 'goacademy', url: 'https://go-academy.online', env: '.env.goacademy' },
  { id: 'muller', url: 'https://academiamuller.online', env: '.env.muller' },
  { id: 'musk', url: 'https://campus.escuelamusk.com', env: '.env.musk' },
  { id: 'rasacademy', url: 'https://rasacademy.online', env: '.env.rasacademy' },
  { id: 'inspiringacademy', url: 'https://inspiringacademy.online', env: '.env.inspiringacademy' },
  { id: 'academiafertil', url: 'https://academiafertil.online', env: '.env.academiafertil' }
];

function printUsage() {
  console.log(`Uso: node .agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs [opciones]

Selección de alcance (obligatorio salvo --list-targets / --help):
  --list-targets          Lista los targets configurados y sale (exit 0)
  --targets <a,b,c>       Despliega/audita solo los targets indicados por alias o URL
  --all                   Selecciona todos los targets configurados
  --retry-failed          Reintenta solo los targets fallidos de ${LAST_REPORT_REL}

Modo y ejecución:
  --check-only            Auditoría de versiones sin empaquetar ni subir ZIP (dry-run)
  --force                 Pasa --force a sync-moodle-plugins.js
  --plugin <nombre>       Filtra un plugin específico (--plugin <nombre>)
  --concurrency <n>       Workers en paralelo (default: ${DEFAULT_CONCURRENCY}, máx seguro: ${MAX_SAFE_CONCURRENCY})
  --unsafe-concurrency    Permite --concurrency > ${MAX_SAFE_CONCURRENCY} bajo tu propio riesgo
  --with-build            Ejecuta "npm run build:moodle" UNA vez antes del pool (por defecto SKIP_BUILD=1)
  --headed                Ejecuta Chrome visible (HEADLESS=false; recomendado con --concurrency 1)
  --help, -h              Muestra esta ayuda`);
}

function parseCliArgs(argv) {
  const opts = {
    listTargets: false,
    help: false,
    targetsRaw: null,
    all: false,
    retryFailed: false,
    checkOnly: false,
    force: false,
    plugin: null,
    concurrency: DEFAULT_CONCURRENCY,
    unsafeConcurrency: false,
    withBuild: false,
    headed: false
  };

  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--help' || arg === '-h') {
      opts.help = true;
    } else if (arg === '--list-targets') {
      opts.listTargets = true;
    } else if (arg === '--all') {
      opts.all = true;
    } else if (arg === '--retry-failed') {
      opts.retryFailed = true;
    } else if (arg === '--check-only') {
      opts.checkOnly = true;
    } else if (arg === '--force') {
      opts.force = true;
    } else if (arg === '--unsafe-concurrency') {
      opts.unsafeConcurrency = true;
    } else if (arg === '--with-build') {
      opts.withBuild = true;
    } else if (arg === '--headed') {
      opts.headed = true;
    } else if (arg === '--targets') {
      const next = argv[++i];
      if (!next || next.startsWith('--')) {
        throw new Error('Falta el valor para --targets (ejemplo: --targets viasano,lts).');
      }
      opts.targetsRaw = next;
    } else if (arg.startsWith('--targets=')) {
      opts.targetsRaw = arg.slice('--targets='.length);
    } else if (arg === '--plugin') {
      const next = argv[++i];
      if (!next || next.startsWith('--')) {
        throw new Error('Falta el valor para --plugin.');
      }
      opts.plugin = next;
    } else if (arg.startsWith('--plugin=')) {
      opts.plugin = arg.slice('--plugin='.length);
    } else if (arg === '--concurrency') {
      const next = argv[++i];
      if (!next || next.startsWith('--')) {
        throw new Error('Falta el valor numérico para --concurrency.');
      }
      opts.concurrency = Number(next);
    } else if (arg.startsWith('--concurrency=')) {
      opts.concurrency = Number(arg.slice('--concurrency='.length));
    } else {
      throw new Error(`Flag desconocido: ${arg}. Usa --help para ver las opciones válidas.`);
    }
  }

  return opts;
}

function listTargets() {
  console.log('Targets configurados:');
  console.log(`${'Alias'.padEnd(18)} | ${'URL'.padEnd(42)} | Env`);
  console.log('-'.repeat(80));
  for (const t of TARGETS) {
    console.log(`${t.id.padEnd(18)} | ${t.url.padEnd(42)} | ${t.env}`);
  }
}

function resolveSelectedTargets(opts) {
  const scopeFlags = [Boolean(opts.targetsRaw !== null), opts.all, opts.retryFailed].filter(Boolean).length;
  if (scopeFlags === 0) {
    throw new Error(
      'Debes especificar explícitamente el alcance con --targets <a,b,c>, --all o --retry-failed (o usa --list-targets / --help).'
    );
  }
  if (scopeFlags > 1) {
    throw new Error('Usa solo una opción de alcance entre --targets, --all y --retry-failed.');
  }

  if (opts.all) {
    return [...TARGETS];
  }

  if (opts.targetsRaw !== null) {
    const requested = opts.targetsRaw
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean);

    if (requested.length === 0) {
      throw new Error('--targets no contiene ningún alias válido.');
    }

    const selected = [];
    const seen = new Set();
    const unknown = [];

    for (const token of requested) {
      const norm = token.toLowerCase().replace(/\/+$/, '');
      const match = TARGETS.find(
        (t) => t.id.toLowerCase() === norm || t.url.toLowerCase().replace(/\/+$/, '') === norm
      );
      if (!match) {
        unknown.push(token);
      } else if (!seen.has(match.id)) {
        seen.add(match.id);
        selected.push(match);
      }
    }

    if (unknown.length > 0) {
      const validIds = TARGETS.map((t) => t.id).join(', ');
      throw new Error(`Target(s) desconocido(s): ${unknown.join(', ')}. Válidos: ${validIds}`);
    }

    return selected;
  }

  // --retry-failed
  if (!fs.existsSync(LAST_REPORT_ABS)) {
    throw new Error(`No existe reporte previo en ${LAST_REPORT_REL} para ejecutar --retry-failed.`);
  }

  let report;
  try {
    report = JSON.parse(fs.readFileSync(LAST_REPORT_ABS, 'utf8'));
  } catch (err) {
    throw new Error(`No se pudo parsear ${LAST_REPORT_REL}: ${err.message}`);
  }

  const failedIds = (Array.isArray(report.results) ? report.results : [])
    .filter((r) => r.status !== 'success')
    .map((r) => r.target);

  if (failedIds.length === 0) {
    return [];
  }

  return TARGETS.filter((t) => failedIds.includes(t.id));
}

function runSingleBuild() {
  return new Promise((resolve, reject) => {
    console.log('>>> [PRE-POOL BUILD] Ejecutando "npm run build:moodle" una sola vez...');
    const npmCmd = process.platform === 'win32' ? 'npm.cmd' : 'npm';
    const child = spawn(npmCmd, ['run', 'build:moodle'], {
      cwd: PROJECT_ROOT,
      env: process.env,
      stdio: 'inherit'
    });

    child.on('error', (err) => reject(err));
    child.on('close', (code) => {
      if (code === 0) {
        console.log('<<< [PRE-POOL BUILD] Build completado.\n');
        resolve();
      } else {
        reject(new Error(`El build previo falló con código ${code}. Despliegue cancelado.`));
      }
    });
  });
}

function runWorker(target, opts, mode) {
  return new Promise((resolve) => {
    const tStart = Date.now();
    const logRel = path.join('scratch', `deploy_worker_${target.id}.log`);
    const logAbs = path.join(PROJECT_ROOT, logRel);
    const logStream = fs.createWriteStream(logAbs, { flags: 'w' });

    const args = [SYNC_SCRIPT_REL, '--url', target.url];
    if (opts.checkOnly) {
      args.push('--check-only');
    } else {
      args.push('--confirm-target');
    }
    if (opts.force) {
      args.push('--force');
    }
    if (opts.plugin) {
      args.push('--plugin', opts.plugin);
    }

    const env = {
      ...process.env,
      SKIP_BUILD: '1',
      HEADLESS: opts.headed ? 'false' : 'true'
    };
    if (!opts.checkOnly) {
      env.CONFIRM_TARGET = '1';
    }

    console.log(`>>> [WORKER START] ${target.id} (${target.url}) -> ${logRel}`);

    const child = spawn(process.execPath, args, {
      cwd: PROJECT_ROOT,
      env,
      stdio: ['ignore', 'pipe', 'pipe']
    });

    let stdoutData = '';

    child.stdout.on('data', (chunk) => {
      const text = chunk.toString();
      stdoutData += text;
      logStream.write(text);
      process.stdout.write(`[${target.id}] ${text}`);
    });

    child.stderr.on('data', (chunk) => {
      const text = chunk.toString();
      logStream.write(text);
      process.stderr.write(`[${target.id}:ERR] ${text}`);
    });

    child.on('error', (err) => {
      const msg = `\nError al lanzar worker: ${err.message}\n`;
      logStream.write(msg);
      logStream.end();
      const durationMs = Date.now() - tStart;
      resolve({
        target: target.id,
        url: target.url,
        status: 'failed',
        detail: 'spawn_error',
        durationMs,
        exitCode: 1,
        logPath: logRel,
        timestamp: new Date().toISOString(),
        mode
      });
    });

    child.on('close', (code) => {
      logStream.end();
      const durationMs = Date.now() - tStart;
      const exitCode = code ?? 1;

      let isSuccess = false;
      let detail = 'error';

      if (opts.checkOnly) {
        isSuccess = exitCode === 0;
        detail = isSuccess
          ? 'in_sync'
          : stdoutData.includes('Existen discrepancias')
            ? 'drift_detected'
            : 'error';
      } else {
        isSuccess = exitCode === 0 && !stdoutData.includes('ERROR DE PARIDAD');
        detail = isSuccess
          ? stdoutData.includes('ya coinciden')
            ? 'already_synced'
            : 'deployed'
          : 'error';
      }

      const status = isSuccess ? 'success' : 'failed';
      console.log(`<<< [WORKER END] ${target.id} => ${status.toUpperCase()} (${(durationMs / 1000).toFixed(1)}s, exit=${exitCode})`);

      resolve({
        target: target.id,
        url: target.url,
        status,
        detail,
        durationMs,
        exitCode,
        logPath: logRel,
        timestamp: new Date().toISOString(),
        mode
      });
    });
  });
}

async function runPool(items, concurrency, workerFn) {
  const results = new Array(items.length);
  let nextIndex = 0;

  async function consume() {
    while (nextIndex < items.length) {
      const idx = nextIndex++;
      results[idx] = await workerFn(items[idx]);
    }
  }

  const workerCount = Math.min(concurrency, items.length);
  await Promise.all(Array.from({ length: workerCount }, () => consume()));
  return results;
}

function formatDuration(ms) {
  return `${(ms / 1000).toFixed(1)}s`;
}

function printSummaryTable(results) {
  console.log('\ntarget             | status  | duration | log');
  console.log('-------------------+---------+----------+-----------------------------------------');
  for (const r of results) {
    console.log(
      `${r.target.padEnd(18)} | ${r.status.padEnd(7)} | ${formatDuration(r.durationMs).padEnd(8)} | ${r.logPath}`
    );
  }
}

function buildRetryCommand(opts) {
  const parts = ['node', '.agents/skills/moodle-headless-deploy/scripts/run_deploy.mjs', '--retry-failed'];
  if (opts.checkOnly) parts.push('--check-only');
  if (opts.force) parts.push('--force');
  if (opts.plugin) parts.push('--plugin', opts.plugin);
  if (opts.concurrency !== DEFAULT_CONCURRENCY) parts.push('--concurrency', String(opts.concurrency));
  if (opts.unsafeConcurrency) parts.push('--unsafe-concurrency');
  if (opts.headed) parts.push('--headed');
  return parts.join(' ');
}

async function main() {
  const opts = parseCliArgs(process.argv.slice(2));

  if (opts.help) {
    printUsage();
    process.exit(0);
  }

  if (opts.listTargets) {
    listTargets();
    process.exit(0);
  }

  if (!Number.isInteger(opts.concurrency) || opts.concurrency < 1) {
    throw new Error('--concurrency debe ser un entero positivo.');
  }
  if (opts.concurrency > MAX_SAFE_CONCURRENCY && !opts.unsafeConcurrency) {
    throw new Error(
      `--concurrency ${opts.concurrency} excede el límite seguro (${MAX_SAFE_CONCURRENCY}) para Chrome headless en macOS. Usa <= ${MAX_SAFE_CONCURRENCY} o añade --unsafe-concurrency.`
    );
  }

  if (!fs.existsSync(SYNC_SCRIPT_ABS)) {
    throw new Error(`No se encontró ${SYNC_SCRIPT_REL} en ${PROJECT_ROOT}.`);
  }

  const selectedTargets = resolveSelectedTargets(opts);
  if (opts.retryFailed && selectedTargets.length === 0) {
    console.log(`No hay targets fallidos pendientes en ${LAST_REPORT_REL}. Nada que reintentar.`);
    process.exit(0);
  }

  if (opts.headed && opts.concurrency > 1) {
    console.warn('⚠️  Aviso: --headed con --concurrency > 1 abrirá múltiples ventanas Chrome; se recomienda --concurrency 1.');
  }

  fs.mkdirSync(SCRATCH_DIR, { recursive: true });

  const mode = opts.checkOnly ? 'check-only' : opts.force ? 'force-deploy' : 'deploy';
  const totalStart = Date.now();

  if (opts.withBuild) {
    if (opts.checkOnly) {
      console.log('ℹ️  --with-build omitido porque --check-only no empaqueta ni despliega.');
    } else {
      await runSingleBuild();
    }
  }

  console.log(
    `Iniciando ${mode} | Targets (${selectedTargets.length}): ${selectedTargets.map((t) => t.id).join(', ')} | Concurrencia: ${Math.min(opts.concurrency, selectedTargets.length)} | SKIP_BUILD=1 en workers`
  );

  const results = await runPool(selectedTargets, opts.concurrency, (target) =>
    runWorker(target, opts, mode)
  );

  const totalDurationMs = Date.now() - totalStart;
  const successCount = results.filter((r) => r.status === 'success').length;
  const failCount = results.length - successCount;

  const summaryReport = {
    timestamp: new Date().toISOString(),
    mode,
    withBuild: opts.withBuild && !opts.checkOnly,
    concurrency: opts.concurrency,
    plugin: opts.plugin,
    total: results.length,
    successCount,
    failCount,
    durationMs: totalDurationMs,
    results
  };

  fs.writeFileSync(LAST_REPORT_ABS, JSON.stringify(summaryReport, null, 2), 'utf8');

  printSummaryTable(results);
  console.log(`\nResumen: ${successCount}/${results.length} exitosos en ${formatDuration(totalDurationMs)}. Reporte: ${LAST_REPORT_REL}`);

  if (failCount > 0) {
    console.error(`\nFallaron ${failCount} target(s). Para reintentar solo los fallidos ejecuta:`);
    console.error(`  ${buildRetryCommand(opts)}`);
    process.exit(1);
  }

  process.exit(0);
}

main().catch((err) => {
  console.error(`ERROR: ${err.message}`);
  process.exit(1);
});
