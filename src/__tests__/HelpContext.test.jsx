import React from 'react';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { HelpProvider, useHelp, resolveViewId } from '../context/HelpContext';
import { helpRegistry } from '../config/helpRegistry';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

const TestConsumer = () => {
  const { isOpen, viewId, openHelp, closeHelp, toggleHelp } = useHelp();
  return (
    <div>
      <button id="help-button" onClick={() => toggleHelp()}>Toggle Help</button>
      <button onClick={() => openHelp('courses')}>Open Courses Help</button>
      <button onClick={() => closeHelp()}>Close Help</button>
      <input id="test-input" placeholder="Type here" />
      <span data-testid="status">{isOpen ? 'OPEN' : 'CLOSED'}</span>
      <span data-testid="view-id">{viewId}</span>
    </div>
  );
};

describe('HelpContext', () => {
  const originalConfig = window.MANAGEMENT_CONSOLE_CONFIG;

  beforeEach(() => {
    delete window.MANAGEMENT_CONSOLE_CONFIG;
  });

  afterEach(() => {
    window.MANAGEMENT_CONSOLE_CONFIG = originalConfig;
  });

  it('toggleHelp cambia isOpen y closeHelp lo cierra', () => {
    render(
      <HelpProvider>
        <TestConsumer />
      </HelpProvider>
    );

    expect(screen.getByTestId('status').textContent).toBe('CLOSED');
    fireEvent.click(screen.getByText('Toggle Help'));
    expect(screen.getByTestId('status').textContent).toBe('OPEN');
    fireEvent.click(screen.getByText('Close Help'));
    expect(screen.getByTestId('status').textContent).toBe('CLOSED');
  });

  it('tecla ? fuera de un input abre el drawer', () => {
    render(
      <HelpProvider>
        <TestConsumer />
      </HelpProvider>
    );

    expect(screen.getByTestId('status').textContent).toBe('CLOSED');
    fireEvent.keyDown(window, { key: '?' });
    expect(screen.getByTestId('status').textContent).toBe('OPEN');
  });

  it('tecla ? dentro de un input NO abre el drawer', () => {
    render(
      <HelpProvider>
        <TestConsumer />
      </HelpProvider>
    );

    const input = screen.getByPlaceholderText('Type here');
    input.focus();

    fireEvent.keyDown(input, { key: '?' });
    expect(screen.getByTestId('status').textContent).toBe('CLOSED');
  });

  it('en modo embebido no registra listener de teclado ?', () => {
    window.MANAGEMENT_CONSOLE_CONFIG = { embedded: true };

    render(
      <HelpProvider>
        <TestConsumer />
      </HelpProvider>
    );

    fireEvent.keyDown(window, { key: '?' });
    expect(screen.getByTestId('status').textContent).toBe('CLOSED');

    // Pero vía botón sí funciona
    fireEvent.click(screen.getByText('Toggle Help'));
    expect(screen.getByTestId('status').textContent).toBe('OPEN');
  });

  it('tecla Escape cierra el drawer y restaura foco a #help-button', () => {
    render(
      <HelpProvider>
        <TestConsumer />
      </HelpProvider>
    );

    const helpBtn = screen.getByRole('button', { name: 'Toggle Help' });
    fireEvent.click(helpBtn);
    expect(screen.getByTestId('status').textContent).toBe('OPEN');

    fireEvent.keyDown(window, { key: 'Escape' });
    expect(screen.getByTestId('status').textContent).toBe('CLOSED');
    expect(document.activeElement).toBe(helpBtn);
  });

  it('resolveViewId mapea correctamente /courses/:courseId/users/:userId a course-user-detail', () => {
    expect(resolveViewId('/courses/3/users/1')).toBe('course-user-detail');
    expect(resolveViewId('/courses/102/users/55')).toBe('course-user-detail');
    expect(resolveViewId('/courses/102')).toBe('courses-detail');
    expect(resolveViewId('/courses')).toBe('courses');
    expect(resolveViewId('/users/55')).toBe('users-detail');
    expect(resolveViewId('/competencies/scales')).toBe('scales');
    expect(resolveViewId('/competencies/rubrics')).toBe('rubrics');
    expect(resolveViewId('/competencies/rubrics/new')).toBe('rubrics-editor');
    expect(resolveViewId('/competencies/rubrics/51/edit')).toBe('rubrics-editor');
    expect(resolveViewId('/competencies/rubrics/51')).toBe('rubrics-detail');
    expect(resolveViewId('/competencies/12')).toBe('competency-framework-detail');
    expect(resolveViewId('/competencies')).toBe('competencies');
  });

  it('resolveViewId mapea correctamente rutas de learning-paths y my-reports', () => {
    expect(resolveViewId('/learning-paths')).toBe('learning-paths');
    expect(resolveViewId('/learning-paths/42')).toBe('learning-paths-detail');
    expect(resolveViewId('/my-reports')).toBe('my-reports');
    expect(resolveViewId('/my-reports/99')).toBe('my-reports');
  });

  it('resolveViewId normaliza trailing slash, query params y hash', () => {
    expect(resolveViewId('/courses/')).toBe('courses');
    expect(resolveViewId('/categories/?page=2')).toBe('categories');
    expect(resolveViewId('/learning-paths/')).toBe('learning-paths');
    expect(resolveViewId('/learning-paths/?filter=visible#top')).toBe('learning-paths');
    expect(resolveViewId('/learning-paths/42/')).toBe('learning-paths-detail');
    expect(resolveViewId('/my-reports/')).toBe('my-reports');
  });

  it('contrato de paridad: toda ruta de App.jsx resuelve a una entrada válida en helpRegistry sin claves huérfanas', () => {
    const appSource = readFileSync(path.resolve(__dirname, '../App.jsx'), 'utf8');
    const routeMatches = [...appSource.matchAll(/<Route\b[^>]*\bpath=["']([^"']+)["']/g)];
    const routePaths = routeMatches
      .map((match) => match[1])
      .filter((routePath) => routePath !== '*');

    expect(routePaths.length).toBeGreaterThanOrEqual(20);

    const coveredViewIds = new Set();

    for (const routePath of routePaths) {
      const samplePath = routePath.replace(/:[a-zA-Z0-9_]+/g, '123');
      const viewId = resolveViewId(samplePath);

      if (routePath !== '/') {
        expect(viewId).not.toBe('dashboard');
      }

      const entry = helpRegistry[viewId];
      expect(entry).toBeDefined();
      expect(typeof entry.title).toBe('string');
      expect(entry.title.trim().length).toBeGreaterThan(0);
      expect(typeof entry.summary).toBe('string');
      expect(entry.summary.trim().length).toBeGreaterThan(0);
      expect(Array.isArray(entry.actions)).toBe(true);
      expect(entry.actions.length).toBeGreaterThan(0);
      expect(Array.isArray(entry.workflows)).toBe(true);
      expect(entry.workflows.length).toBeGreaterThan(0);

      coveredViewIds.add(viewId);
    }

    const orphanKeys = Object.keys(helpRegistry).filter((key) => !coveredViewIds.has(key));
    expect(orphanKeys).toEqual([]);
  });
});
