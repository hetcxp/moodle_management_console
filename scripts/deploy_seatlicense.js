import fs from 'fs';
import path from 'path';
import { execFileSync } from 'child_process';
import puppeteer from 'puppeteer-core';
import { loadEnv, getChromeExecutable } from './env-helper.js';
import { loginMoodle, takeScreenshot } from './automation-helper.js';
import { waitDelay } from './timer_policy.js';

const ROOT_DIR = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
loadEnv(ROOT_DIR);

const COMPONENT = 'enrol_seatlicense';
const PLUGIN_DIR_NAME = 'seatlicense';
const EXPECTED_VERSION = 2026120400;
const EXPECTED_RELEASE = '1.0.0';
const SCRATCH_DIR = process.env.SCRATCH_DIR || path.resolve(ROOT_DIR, 'scratch');
const PLUGIN_SOURCE_DIR = process.env.SEATLICENSE_DIR || path.resolve(ROOT_DIR, '../seatlicense/enrol');
const ZIP_PATH = process.env.SEATLICENSE_ZIP_PATH || path.resolve(SCRATCH_DIR, `enrol_seatlicense_v${EXPECTED_RELEASE}.zip`);

/**
 * Resolve or build the installable Moodle plugin ZIP package from the standalone enrol_seatlicense repo.
 *
 * @returns {string} Path to the validated plugin ZIP package.
 */
function resolvePluginZip() {
  if (fs.existsSync(ZIP_PATH)) {
    return ZIP_PATH;
  }

  const versionFile = path.join(PLUGIN_SOURCE_DIR, 'version.php');
  if (!fs.existsSync(versionFile)) {
    console.error(`ERROR: Zip file not found at ${ZIP_PATH} and source repo not found at ${PLUGIN_SOURCE_DIR}.`);
    console.error('Set SEATLICENSE_ZIP_PATH or SEATLICENSE_DIR environment variable.');
    process.exit(1);
  }

  fs.mkdirSync(SCRATCH_DIR, { recursive: true });
  const stageParent = fs.mkdtempSync(path.join(SCRATCH_DIR, 'stage_seatlicense_'));
  const stagePluginDir = path.join(stageParent, PLUGIN_DIR_NAME);

  try {
    fs.cpSync(PLUGIN_SOURCE_DIR, stagePluginDir, {
      recursive: true,
      filter: (src) => {
        const base = path.basename(src);
        return !['.git', '.github', '.llm_build', 'node_modules', 'vendor', '.DS_Store'].includes(base);
      }
    });
    execFileSync('zip', ['-rq', ZIP_PATH, PLUGIN_DIR_NAME], { cwd: stageParent });
    console.log(`  Paquete ZIP generado desde ${PLUGIN_SOURCE_DIR}: ${ZIP_PATH}`);
    return ZIP_PATH;
  } finally {
    fs.rmSync(stageParent, { recursive: true, force: true });
  }
}

const rawTargets = process.argv.slice(2).filter((arg) => !arg.startsWith('--'));
const hasConfirm = process.argv.includes('--confirm-target');

if (rawTargets.length === 0 || !hasConfirm) {
  console.error('ERROR: Target URL and --confirm-target are mandatory. Accidental remote mutation prevented.');
  console.error('Usage: node scripts/deploy_seatlicense.js <url> --confirm-target');
  process.exit(1);
}

const RESOLVED_ZIP_PATH = resolvePluginZip();
const TARGET_SITES = rawTargets;

async function deployToSite(baseUrl) {
  console.log(`\n===============================================================`);
  console.log(`  DESPLEGANDO ${COMPONENT} A: ${baseUrl}`);
  console.log(`===============================================================`);

  const browser = await puppeteer.launch({
    executablePath: getChromeExecutable(),
    headless: 'new',
    args: ['--no-sandbox', '--disable-setuid-sandbox']
  });

  const page = await browser.newPage();
  page.setDefaultTimeout(90000);

  try {
    // 1. Iniciar Sesión
    await loginMoodle(page, { baseUrl });

    // 2. Verificar versión actual
    console.log(`  [1/5] Verificando plugins en ${baseUrl}/admin/plugins.php...`);
    await page.goto(`${baseUrl}/admin/plugins.php`, { waitUntil: 'networkidle2', timeout: 60000 });

    const currentStatus = await page.evaluate((comp) => {
      const row = document.querySelector(`tr[class*="name-${comp}"], tr[data-plugin="${comp}"]`);
      if (row) {
        const releaseEl = row.querySelector('.release, .version .release');
        const versionEl = row.querySelector('.versionnumber, .version .versionnumber');
        return {
          installed: true,
          release: releaseEl ? releaseEl.innerText.trim() : '',
          version: versionEl ? parseInt(versionEl.innerText.trim(), 10) : null
        };
      }
      return { installed: false, release: null, version: null };
    }, COMPONENT);

    console.log(`  Estado previo en ${baseUrl}:`, currentStatus);

    if (currentStatus.installed && currentStatus.version >= EXPECTED_VERSION) {
      console.log(`  ✅ Ya se encuentra actualizado a la versión requerida (${currentStatus.version} / ${currentStatus.release}).`);
      await browser.close();
      return;
    }

    // 3. Subir ZIP en /admin/tool/installaddon/index.php
    console.log(`  [2/5] Accediendo al instalador de plugins...`);
    await page.goto(`${baseUrl}/admin/tool/installaddon/index.php`, { waitUntil: 'networkidle2', timeout: 60000 });

    console.log('  Abriendo selector de archivos Filepicker...');
    await page.waitForSelector('.fp-btn-choose', { visible: true, timeout: 30000 });
    await page.$eval('.fp-btn-choose', el => el.scrollIntoView({ behavior: 'instant', block: 'center' }));
    await waitDelay(1000);
    await page.click('.fp-btn-choose');

    await page.waitForSelector('.moodle-dialogue-bd, .fp-repo-upload, .fp-repo-area', { visible: true, timeout: 25000 });

    console.log('  Seleccionando repositorio "Subir un archivo"...');
    await page.evaluate(() => {
      const repos = Array.from(document.querySelectorAll('.fp-repo, .fp-repo-name, .nav-item'));
      const uploadRepo = repos.find(el => {
        const txt = (el.innerText || el.textContent || '').trim().toLowerCase();
        return txt.includes('subir un archivo') || txt.includes('upload a file');
      });
      if (uploadRepo) uploadRepo.click();
    });
    await waitDelay(1500);

    console.log(`  Subiendo archivo: ${path.basename(RESOLVED_ZIP_PATH)}...`);
    const fileInput = await page.waitForSelector('.fp-form-container input[type="file"], input[name="repo_upload_file"], input[type="file"]', {
      timeout: 15000
    });
    await fileInput.uploadFile(RESOLVED_ZIP_PATH);

    await page.waitForSelector('.fp-upload-btn', { visible: true, timeout: 10000 });
    await page.evaluate(() => {
      document.querySelector('.fp-upload-btn').click();
    });

    console.log('  Esperando confirmación de subida al draft...');
    await page.waitForFunction(() => {
      const hasItem = document.querySelector('.fp-file.fp-hascontextmenu') || document.querySelector('#id_zipfile')?.value;
      const isClosed = !document.querySelector('.moodle-dialogue-focused');
      return hasItem && isClosed;
    }, { timeout: 45000 });
    await waitDelay(1500);

    console.log('  Enviando formulario de instalación...');
    const submitInstallBtn = await page.$('#id_submitbutton');
    await Promise.all([
      submitInstallBtn.click(),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 90000 })
    ]);

    // 4. Validar pantalla de validación
    console.log(`  [3/5] Pantalla de validación: ${page.url()}`);
    const validationError = await page.evaluate(() => {
      const danger = document.querySelector('.alert-danger, .validation-error');
      return danger ? danger.innerText.trim() : null;
    });

    if (validationError) {
      await takeScreenshot(page, `error_val_${COMPONENT}`, SCRATCH_DIR);
      throw new Error(`Validación de Moodle falló: ${validationError}`);
    }

    const confirmSelector = [
      'form.singlebutton button[type="submit"]',
      'form.singlebutton input[type="submit"]',
      'form[action*="installaddon"] button[type="submit"]',
      'input[name="installzipconfirm"] + input[type="submit"]',
      'input[name="installzipconfirm"] + button',
      'button.btn-primary',
      'input[value*="Continuar"]',
      'input[value*="Continue"]'
    ].join(', ');

    const confirmBtn = await page.waitForSelector(confirmSelector, { visible: true, timeout: 20000 }).catch(() => null);
    if (!confirmBtn) {
      await takeScreenshot(page, `fallo_confirmacion_${COMPONENT}`, SCRATCH_DIR);
      throw new Error('No se encontró el botón de confirmación de instalación.');
    }

    const confirmText = await page.evaluate(el => el.innerText || el.value, confirmBtn);
    console.log(`  Confirmando validación mediante botón "${confirmText.trim()}"...`);

    await Promise.all([
      confirmBtn.click(),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 120000 })
    ]);

    // 5. Migración de Base de Datos
    console.log('  [4/5] Procesando pasos de migración de Base de Datos...');
    let loopCount = 0;
    while (loopCount < 8) {
      loopCount++;
      const currentUrl = page.url();
      console.log(`    Paso migración BD (${loopCount}): ${currentUrl}`);

      if (currentUrl.includes('admin/index.php?cache=1') || currentUrl.includes('/admin/index.php#') || currentUrl.includes('/admin/plugins.php')) {
        console.log('    Llegada a pantalla final de Notificaciones/Plugins.');
        break;
      }

      await page.waitForFunction(() => document.readyState === 'complete' && !!document.body, { timeout: 30000 }).catch(() => {});
      await waitDelay(3000);

      let progressBtn = null;
      for (let retry = 0; retry < 8; retry++) {
        const progressHandle = await page.evaluateHandle(() => {
          const candidates = Array.from(document.querySelectorAll('button[type="submit"], input[type="submit"], .singlebutton input, .singlebutton button, a.btn, button'));
          const upgradeBtn = candidates.find(el => {
            const txt = (el.value || el.innerText || el.textContent || '').trim().toLowerCase();
            return (txt.includes('actualizar') && (txt.includes('base de datos') || txt.includes('moodle'))) ||
                   (txt.includes('upgrade') && (txt.includes('database') || txt.includes('moodle')));
          });
          if (upgradeBtn) return upgradeBtn;

          const continueBtn = candidates.find(el => {
            const txt = (el.value || el.innerText || el.textContent || '').trim().toLowerCase();
            return txt.includes('continuar') || txt.includes('continue');
          });
          if (continueBtn) return continueBtn;

          const saveBtn = candidates.find(el => {
            const txt = (el.value || el.innerText || el.textContent || '').trim().toLowerCase();
            return txt.includes('guardar cambios') || txt.includes('save changes');
          });
          return saveBtn || null;
        });

        progressBtn = progressHandle.asElement();
        if (progressBtn) break;
        await waitDelay(2000);
      }

      if (progressBtn) {
        const btnText = await page.evaluate(el => el.value || el.innerText, progressBtn);
        console.log(`    Presionando botón de progreso: "${btnText.trim()}"...`);
        try {
          await Promise.all([
            progressBtn.click(),
            page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 180000 }).catch(() => {})
          ]);
          await waitDelay(3000);
        } catch (err) {
          console.log(`    Navegación concluida o botón no interactivo (${err.message}).`);
          break;
        }
      } else {
        console.log('    No quedan pantallas pendientes de migración de BD.');
        break;
      }
    }

    // 6. Purga de Cachés
    console.log(`  [5/5] Purgando cachés en ${baseUrl}/admin/purgecaches.php...`);
    try {
      await page.goto(`${baseUrl}/admin/purgecaches.php`, { waitUntil: 'domcontentloaded', timeout: 60000 });
      const purgeBtn = await page.waitForSelector(
        'form.mform input[type="submit"], #id_submitbutton, input[type="submit"][value*="Purgar"], input[type="submit"][value*="Purge"]',
        { timeout: 20000 }
      ).catch(() => null);
      if (purgeBtn) {
        await Promise.all([
          purgeBtn.click(),
          page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 120000 }).catch(() => {})
        ]);
        console.log('  Cachés purgadas exitosamente.');
      }
    } catch (e) {
      console.warn(`  Aviso al purgar cachés: ${e.message}`);
    }

    // 7. Verificación final
    console.log(`  Verificando resultado final en ${baseUrl}/admin/plugins.php...`);
    await page.goto(`${baseUrl}/admin/plugins.php`, { waitUntil: 'networkidle2', timeout: 60000 });
    const finalStatus = await page.evaluate((comp) => {
      const row = document.querySelector(`tr[class*="name-${comp}"], tr[data-plugin="${comp}"]`);
      if (row) {
        const releaseEl = row.querySelector('.release, .version .release');
        const versionEl = row.querySelector('.versionnumber, .version .versionnumber');
        return {
          installed: true,
          release: releaseEl ? releaseEl.innerText.trim() : '',
          version: versionEl ? parseInt(versionEl.innerText.trim(), 10) : null
        };
      }
      return { installed: false, release: null, version: null };
    }, COMPONENT);

    console.log(`  🎉 Resultado Final en ${baseUrl}:`, finalStatus);
    if (finalStatus.version !== EXPECTED_VERSION) {
      throw new Error(`Discrepancia de versión en ${baseUrl}: se esperaba ${EXPECTED_VERSION}, se obtuvo ${finalStatus.version}`);
    }

  } catch (error) {
    console.error(`  ❌ Error durante el despliegue en ${baseUrl}:`, error.message);
    await takeScreenshot(page, `error_despliegue_${baseUrl.replace(/[^a-zA-Z0-9]/g, '_')}`, SCRATCH_DIR);
    throw error;
  } finally {
    await browser.close();
  }
}

async function main() {
  for (const site of TARGET_SITES) {
    await deployToSite(site);
  }
  console.log('\n===============================================================');
  console.log('  ✅ DESPLIEGUE EN TODOS LOS SITIOS COMPLETADO CON ÉXITO');
  console.log('===============================================================');
}

main().catch(err => {
  console.error('\n❌ Proceso de despliegue fallido:', err);
  process.exit(1);
});
