/**
 * Política centralizada de espera para scripts de automatización CLI.
 *
 * @param {number} ms Milisegundos a esperar.
 * @returns {Promise<void>}
 */
export function waitDelay(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}
