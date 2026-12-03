/* eslint-disable react-refresh/only-export-components */
import React, { createContext, useContext, useState, useEffect, useCallback, useMemo } from 'react';
import { useLocation } from 'wouter';
import { helpRegistry } from '../config/helpRegistry';

export const HelpContext = createContext(null);

export function resolveViewId(pathname) {
  const normalized = pathname ? pathname.split(/[?#]/)[0].replace(/\/+$/, '') || '/' : '/';
  if (normalized === '/') return 'dashboard';
  if (normalized.startsWith('/courses/') && normalized.includes('/users/')) return 'course-user-detail';
  if (normalized.startsWith('/courses/')) return 'courses-detail';
  if (normalized === '/courses') return 'courses';
  if (normalized.startsWith('/categories/')) return 'categories-detail';
  if (normalized === '/categories') return 'categories';
  if (normalized.startsWith('/users/')) return 'users-detail';
  if (normalized === '/users') return 'users';
  if (normalized.startsWith('/cohorts/')) return 'cohorts-detail';
  if (normalized === '/cohorts') return 'cohorts';
  if (normalized.includes('/competency/')) return 'competency-detail';
  if (normalized === '/competencies/scales' || normalized.startsWith('/competencies/scales/')) return 'scales';
  if (normalized === '/competencies/rubrics/new' || (normalized.startsWith('/competencies/rubrics/') && normalized.endsWith('/edit'))) return 'rubrics-editor';
  if (normalized.startsWith('/competencies/rubrics/')) return 'rubrics-detail';
  if (normalized === '/competencies/rubrics') return 'rubrics';
  if (normalized.match(/^\/competencies\/[^/]+$/)) return 'competency-framework-detail';
  if (normalized === '/competencies') return 'competencies';
  if (normalized.startsWith('/reports')) return 'reports';
  if (normalized.startsWith('/learning-paths/')) return 'learning-paths-detail';
  if (normalized === '/learning-paths') return 'learning-paths';
  if (normalized.startsWith('/seat-licenses/')) return 'seat-licenses-detail';
  if (normalized === '/seat-licenses') return 'seat-licenses';
  if (normalized === '/my-reports' || normalized.startsWith('/my-reports/')) return 'my-reports';
  return 'dashboard';
}

export function HelpProvider({ children }) {
  const [isOpen, setIsOpen] = useState(false);
  const [customViewId, setCustomViewId] = useState(null);
  const [location] = useLocation();

  const derivedViewId = useMemo(() => resolveViewId(location), [location]);
  const viewId = customViewId || derivedViewId;
  const helpData = useMemo(() => helpRegistry[viewId] || null, [viewId]);

  const open = useCallback((targetViewId) => {
    if (targetViewId && typeof targetViewId === 'string') {
      setCustomViewId(targetViewId);
    } else {
      setCustomViewId(null);
    }
    setIsOpen(true);
  }, []);

  const close = useCallback(() => {
    setIsOpen(false);
    setCustomViewId(null);
  }, []);

  const toggle = useCallback((targetViewId) => {
    setIsOpen(prev => {
      if (prev) {
        setCustomViewId(null);
        return false;
      }
      if (targetViewId && typeof targetViewId === 'string') {
        setCustomViewId(targetViewId);
      } else {
        setCustomViewId(null);
      }
      return true;
    });
  }, []);

  useEffect(() => {
    if (typeof window === 'undefined') return;
    if (window.MANAGEMENT_CONSOLE_CONFIG?.embedded === true) return;

    const handleKeyDown = (e) => {
      const isQuestionMark = e.key === '?' || (e.shiftKey && e.key === '/');
      if (isQuestionMark) {
        const active = document.activeElement;
        const isInput = active && (
          ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName) ||
          active.isContentEditable ||
          active.getAttribute('contenteditable') === 'true'
        );
        if (isInput) return;
        e.preventDefault();
        toggle();
      } else if (e.key === 'Escape' && isOpen) {
        e.preventDefault();
        close();
        const helpBtn = document.getElementById('help-button');
        if (helpBtn) {
          helpBtn.focus();
        }
      }
    };

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isOpen, toggle, close]);

  const value = useMemo(() => ({
    isOpen,
    viewId,
    helpData,
    open,
    close,
    toggle,
    openHelp: open,
    closeHelp: close,
    toggleHelp: toggle
  }), [isOpen, viewId, helpData, open, close, toggle]);

  return (
    <HelpContext.Provider value={value}>
      {children}
    </HelpContext.Provider>
  );
}

const defaultHelpContext = {
  isOpen: false,
  viewId: 'dashboard',
  helpData: helpRegistry.dashboard || null,
  open: () => {},
  close: () => {},
  toggle: () => {},
  openHelp: () => {},
  closeHelp: () => {},
  toggleHelp: () => {}
};

export function useHelp() {
  const context = useContext(HelpContext);
  return context || defaultHelpContext;
}
