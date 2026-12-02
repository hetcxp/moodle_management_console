export function scheduleTimeout(callback, delayMs = 0) {
  if (typeof callback !== 'function') {
    return () => {};
  }

  const numericDelay = Number(delayMs);
  const safeDelay = Number.isFinite(numericDelay) ? Math.max(0, numericDelay) : 0;

  let cancelled = false;
  let timerId = setTimeout(() => {
    timerId = null;
    if (!cancelled) {
      callback();
    }
  }, safeDelay);

  return () => {
    cancelled = true;
    if (timerId !== null) {
      clearTimeout(timerId);
      timerId = null;
    }
  };
}

export function createDebounce(callback, delayMs = 0) {
  let cancelPending = null;

  const cancel = () => {
    if (cancelPending) {
      cancelPending();
      cancelPending = null;
    }
  };

  const run = (...args) => {
    cancel();
    if (typeof callback !== 'function') {
      return;
    }
    cancelPending = scheduleTimeout(() => {
      cancelPending = null;
      callback(...args);
    }, delayMs);
  };

  return { run, cancel };
}

export function createAbortTimeout(timeoutMs = 15000, externalSignal = null) {
  if (typeof AbortController === 'undefined') {
    return { signal: externalSignal ?? undefined, clear: () => {} };
  }

  const controller = new AbortController();
  let cancelTimer = () => {};
  let removeExternalListener = () => {};

  const clear = () => {
    cancelTimer();
    cancelTimer = () => {};
    removeExternalListener();
    removeExternalListener = () => {};
  };

  const abortWithExternalReason = () => {
    if (externalSignal && externalSignal.reason !== undefined) {
      controller.abort(externalSignal.reason);
      return;
    }
    controller.abort();
  };

  if (externalSignal) {
    if (externalSignal.aborted) {
      abortWithExternalReason();
      return { signal: controller.signal, clear };
    }

    if (typeof externalSignal.addEventListener === 'function') {
      const onExternalAbort = () => {
        clear();
        abortWithExternalReason();
      };
      externalSignal.addEventListener('abort', onExternalAbort, { once: true });
      removeExternalListener = () => {
        if (typeof externalSignal.removeEventListener === 'function') {
          externalSignal.removeEventListener('abort', onExternalAbort);
        }
      };
    }
  }

  const numericTimeout = timeoutMs === null || timeoutMs === false ? NaN : Number(timeoutMs);
  if (Number.isFinite(numericTimeout) && numericTimeout >= 0) {
    cancelTimer = scheduleTimeout(() => {
      clear();
      controller.abort();
    }, numericTimeout);
  }

  return { signal: controller.signal, clear };
}
