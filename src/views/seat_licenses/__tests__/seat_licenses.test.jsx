import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '../../../components/ui/Toast';
import { HelpProvider } from '../../../context/HelpContext';
import { SeatLicensesView } from '../../SeatLicensesView';
import { SeatLicenseDetailView } from '../../SeatLicenseDetailView';
import * as seatLicenseQueries from '../../../hooks/queries/useSeatLicenseQueries';

vi.mock('../../../hooks/queries/useSeatLicenseQueries', () => ({
  useCheckSeatLicenseDependencies: vi.fn(),
  useSeatLicensesOverview: vi.fn(),
  useSeatLicenseDetail: vi.fn(),
  useSeatLicenseAction: vi.fn(),
  useSeatLicenseBind: vi.fn(),
  useSeatLicenseRevokeSeat: vi.fn(),
}));

vi.mock('../../../hooks/queries/useCourseQueries', () => ({
  useCourses: vi.fn(() => ({
    data: { courses: [] },
    isLoading: false,
  })),
}));

vi.mock('../../../context/AuthContext', () => ({
  useAuth: vi.fn(() => ({
    permissions: {
      is_siteadmin: 1,
      can_config_site: 1,
      is_licensed: 1,
    },
    isLicensed: true,
  })),
}));

const createWrapper = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });
  const TestWrapper = ({ children }) => (
    <QueryClientProvider client={queryClient}>
      <HelpProvider>
        <ToastProvider>
          {children}
        </ToastProvider>
      </HelpProvider>
    </QueryClientProvider>
  );
  TestWrapper.displayName = 'SeatLicenseTestWrapper';
  return TestWrapper;
};

describe('Seat Licenses - Views & Operational Flows', () => {
  beforeEach(() => {
    vi.mocked(seatLicenseQueries.useSeatLicenseAction).mockReturnValue({
      mutateAsync: vi.fn(),
      isPending: false,
    });
    vi.mocked(seatLicenseQueries.useSeatLicenseBind).mockReturnValue({
      mutateAsync: vi.fn(),
      isPending: false,
    });
    vi.mocked(seatLicenseQueries.useSeatLicenseRevokeSeat).mockReturnValue({
      mutateAsync: vi.fn(),
      isPending: false,
    });
    vi.mocked(seatLicenseQueries.useSeatLicensesOverview).mockReturnValue({
      data: undefined,
      isLoading: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });
    vi.mocked(seatLicenseQueries.useSeatLicenseDetail).mockReturnValue({
      data: undefined,
      isLoading: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });
  });

  afterEach(() => {
    vi.clearAllMocks();
  });

  describe('DependencyGuardCard (enrol_seatlicense)', () => {
    it('renderiza DependencyGuardCard cuando enrol_seatlicense falta y permite reverificar', () => {
      const refetchDeps = vi.fn();
      vi.mocked(seatLicenseQueries.useCheckSeatLicenseDependencies).mockReturnValue({
        data: {
          installed: false,
          enabled: false,
          missing: ['enrol_seatlicense'],
        },
        isLoading: false,
        isError: false,
        refetch: refetchDeps,
      });

      render(<SeatLicensesView onNavigateToDetail={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      expect(screen.getByText('Dependencia de Moodle requerida no disponible')).toBeDefined();
      expect(screen.getAllByText('enrol_seatlicense').length).toBeGreaterThanOrEqual(1);
      expect(
        screen.getByText(/El módulo de Licencias por Cupos requiere tener instalado y habilitado/i)
      ).toBeDefined();

      const retryBtn = screen.getByRole('button', { name: /Reverificar/i });
      fireEvent.click(retryBtn);
      expect(refetchDeps).toHaveBeenCalledTimes(1);
    });

    it('renderiza DependencyGuardCard con mensaje específico cuando enrol_seatlicense está instalado pero deshabilitado', () => {
      vi.mocked(seatLicenseQueries.useCheckSeatLicenseDependencies).mockReturnValue({
        data: {
          installed: true,
          enabled: false,
          missing: ['enrol_seatlicense'],
        },
        isLoading: false,
        isError: false,
        refetch: vi.fn(),
      });

      render(<SeatLicensesView onNavigateToDetail={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      expect(screen.getByText('Dependencia de Moodle requerida no disponible')).toBeDefined();
      expect(
        screen.getByText(/actualmente se encuentra deshabilitado para nuevas matrículas/i)
      ).toBeDefined();
    });

    it('renderiza DependencyGuardCard en SeatLicenseDetailView si enrol_seatlicense está deshabilitado', () => {
      vi.mocked(seatLicenseQueries.useCheckSeatLicenseDependencies).mockReturnValue({
        data: {
          installed: true,
          enabled: false,
          missing: [],
        },
        isLoading: false,
        error: null,
      });

      render(<SeatLicenseDetailView id={11} onBack={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      expect(screen.getByText('Dependencia de Moodle requerida no disponible')).toBeDefined();
      expect(screen.getAllByText('enrol_seatlicense').length).toBeGreaterThanOrEqual(1);
    });
  });

  describe('SeatLicensesView - KPIs y Listado Operativo', () => {
    const mockOverview = {
      kpis: {
        totallicenses: 2,
        totalseats: 50,
        inuseseats: 18,
        pendingusers: 7,
        availableseats: 32,
        expiredseats: 2,
        usagebreakdown: {
          standard: 10,
          reusable: 8,
          directsource: 12,
          cohortsource: 6,
        },
      },
      items: [
        {
          id: 11,
          name: 'Licencia Corporativa 2026',
          reference: 'CORP-2026',
          licensetype: 1,
          allocations: 30,
          inuseseats: 12,
          consumedseats: 12,
          pendingusers: 4,
          availableseats: 18,
          linkedcoursescount: 3,
          linkeduserscount: 5,
          linkedcohortscount: 1,
          status: 1,
          validfrom: 0,
          expiresafter: 0,
          validlengthdays: 90,
          cutoffdate: 0,
        },
        {
          id: 12,
          name: 'Licencia Onboarding',
          reference: 'ONB-01',
          licensetype: 0,
          allocations: 20,
          inuseseats: 0,
          consumedseats: 0,
          pendingusers: 3,
          availableseats: 20,
          linkedcoursescount: 1,
          linkeduserscount: 3,
          linkedcohortscount: 0,
          status: 1,
          validfrom: 0,
          expiresafter: 0,
          validlengthdays: 0,
          cutoffdate: 0,
        },
      ],
      total: 2,
    };

    beforeEach(() => {
      vi.mocked(seatLicenseQueries.useCheckSeatLicenseDependencies).mockReturnValue({
        data: {
          installed: true,
          enabled: true,
          missing: [],
        },
        isLoading: false,
        isError: false,
        refetch: vi.fn(),
      });
      vi.mocked(seatLicenseQueries.useSeatLicensesOverview).mockReturnValue({
        data: mockOverview,
        isLoading: false,
        isFetching: false,
        error: null,
        refetch: vi.fn(),
      });
    });

    it('renderiza los KPIs (totalseats, inuseseats, pendingusers, availableseats) y el listado operativo', () => {
      const onNavigateToDetail = vi.fn();
      render(<SeatLicensesView onNavigateToDetail={onNavigateToDetail} />, {
        wrapper: createWrapper(),
      });

      expect(screen.getByText('Licencias por Cupos')).toBeDefined();

      // KPIs operativos
      expect(screen.getByText('Cupos Totales')).toBeDefined();
      expect(screen.getByText('50')).toBeDefined();
      expect(screen.getByText('En Uso Confirmado')).toBeDefined();
      expect(screen.getByText('18')).toBeDefined();
      expect(screen.getByText('Pendientes de Confirmar')).toBeDefined();
      expect(screen.getAllByText('7').length).toBeGreaterThanOrEqual(1);
      expect(screen.getByText('Disponibles / Expirados')).toBeDefined();
      expect(screen.getByText('32')).toBeDefined();

      // Listado operativo
      expect(screen.getByText('Licencia Corporativa 2026')).toBeDefined();
      expect(screen.getByText('CORP-2026')).toBeDefined();
      expect(screen.getAllByText('Reusable').length).toBeGreaterThan(0);
      expect(screen.getByText('12 / 30 en uso')).toBeDefined();
      expect(screen.getByText('4 pendientes')).toBeDefined();
      expect(screen.getByText('18 libres')).toBeDefined();

      expect(screen.getByText('Licencia Onboarding')).toBeDefined();
      expect(screen.getAllByText('Standard').length).toBeGreaterThan(0);

      // Navegación al detalle
      const detailBtn = screen.getByRole('button', { name: 'Ver detalle de Licencia Corporativa 2026' });
      fireEvent.click(detailBtn);
      expect(onNavigateToDetail).toHaveBeenCalledWith('seat-license', 11);
    });

    it('deshabilita eliminación cuando la licencia tiene cupos consumidos y la permite si está sin uso', () => {
      render(<SeatLicensesView onNavigateToDetail={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      const lockedDeleteBtn = screen.getByRole('button', { name: 'Eliminar licencia Licencia Corporativa 2026' });
      expect(lockedDeleteBtn.disabled).toBe(true);

      const allowedDeleteBtn = screen.getByRole('button', { name: 'Eliminar licencia Licencia Onboarding' });
      expect(allowedDeleteBtn.disabled).toBe(false);
    });
  });

  describe('SeatLicenseDetailView - Tabs y Detalle por Titular', () => {
    const mockDetail = {
      license: {
        id: 11,
        name: 'Licencia Corporativa 2026',
        reference: 'CORP-2026',
        licensetype: 1,
        allocations: 30,
        inuseseats: 12,
        consumedseats: 12,
        pendingusers: 4,
        availableseats: 18,
        expiredseats: 1,
        linkedcoursescount: 2,
        linkeduserscount: 1,
        linkedcohortscount: 1,
        status: 1,
        validfrom: 0,
        expiresafter: 0,
        validlengthdays: 90,
        cutoffdate: 0,
      },
      courses: [
        {
          id: 1,
          courseid: 101,
          fullname: 'Curso Seguridad',
          shortname: 'SEG-101',
          categoryname: 'Compliance',
          visible: 1,
          timecreated: 1700000000,
        },
        {
          id: 2,
          courseid: 102,
          fullname: 'Curso Liderazgo',
          shortname: 'LID-102',
          categoryname: 'Management',
          visible: 1,
          timecreated: 1700000000,
        },
      ],
      users: [
        {
          id: 1,
          userid: 201,
          fullname: 'Ana Torres',
          email: 'ana@example.com',
          suspended: 0,
          timecreated: 1700000000,
        },
      ],
      cohorts: [
        {
          id: 1,
          cohortid: 301,
          name: 'Cohorte Ventas',
          idnumber: 'VNT-01',
          memberscount: 15,
          timecreated: 1700000000,
        },
      ],
      seats: [
        {
          userid: 201,
          fullname: 'Ana Torres',
          email: 'ana@example.com',
          allocsource: 'cohort',
          cohortname: 'Cohorte Ventas',
          seatstate: 'in_use',
          activatedcourses: 1,
          totalcourses: 2,
          progress: 50,
          timeexpires: 0,
          courses: [
            {
              allocid: 1,
              courseid: 101,
              coursename: 'Curso Seguridad',
              shortname: 'SEG-101',
              state: 'in_use',
              progress: 100,
              completedactivities: 4,
              totalactivities: 4,
              coursecompleted: true,
              timeallocated: 1700000000,
              timestarted: 1700001000,
              timeexpires: 0,
            },
            {
              allocid: 2,
              courseid: 102,
              coursename: 'Curso Liderazgo',
              shortname: 'LID-102',
              state: 'allocated',
              progress: 0,
              completedactivities: 0,
              totalactivities: 3,
              coursecompleted: false,
              timeallocated: 1700000000,
              timestarted: 0,
              timeexpires: 0,
            },
          ],
        },
      ],
      total: 1,
    };

    beforeEach(() => {
      vi.mocked(seatLicenseQueries.useCheckSeatLicenseDependencies).mockReturnValue({
        data: {
          installed: true,
          enabled: true,
          missing: [],
        },
        isLoading: false,
        error: null,
      });
      vi.mocked(seatLicenseQueries.useSeatLicenseDetail).mockReturnValue({
        data: mockDetail,
        isLoading: false,
        isFetching: false,
        error: null,
        refetch: vi.fn(),
      });
    });

    it('renderiza tabs (Uso operativo, Cursos vinculados, Usuarios y cohortes) y el detalle expandible por titular', () => {
      render(<SeatLicenseDetailView id={11} onBack={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      expect(screen.getByRole('heading', { name: 'Licencia Corporativa 2026' })).toBeDefined();
      expect(screen.getByText('1 cupo por usuario (multicurso)')).toBeDefined();

      // Tabs requeridos
      const usageTab = screen.getByRole('tab', { name: /Uso operativo/i });
      const coursesTab = screen.getByRole('tab', { name: /Cursos vinculados/i });
      const bindingsTab = screen.getByRole('tab', { name: /Usuarios y cohortes/i });
      expect(usageTab).toBeDefined();
      expect(coursesTab).toBeDefined();
      expect(bindingsTab).toBeDefined();
      expect(usageTab.getAttribute('aria-selected')).toBe('true');

      // Detalle de titular por asiento en Uso operativo
      expect(screen.getByText('Ana Torres')).toBeDefined();
      expect(screen.getByText('Cohorte: Cohorte Ventas')).toBeDefined();
      expect(screen.getByText('En uso (1 cupo)')).toBeDefined();
      expect(screen.getByText('1 de 2 confirmados')).toBeDefined();

      // Expandir detalle de cursos del titular
      const expandBtn = screen.getByRole('button', { name: 'Ver cursos de Ana Torres' });
      fireEvent.click(expandBtn);

      expect(screen.getByText('Detalle de cursos vinculados para Ana Torres')).toBeDefined();
      expect(screen.getAllByText('Curso Seguridad').length).toBeGreaterThan(0);
      expect(screen.getAllByText('Curso Liderazgo').length).toBeGreaterThan(0);
      expect(screen.getAllByText('Pendiente de confirmar').length).toBeGreaterThan(0);

      // Cambiar a tab Cursos vinculados
      fireEvent.click(coursesTab);
      expect(coursesTab.getAttribute('aria-selected')).toBe('true');
      expect(screen.getByText('Propagación automática a usuarios y cohortes vinculadas')).toBeDefined();
      expect(screen.getByText('Curso Seguridad')).toBeDefined();
      expect(screen.getByText('Curso Liderazgo')).toBeDefined();

      // Cambiar a tab Usuarios y cohortes
      fireEvent.click(bindingsTab);
      expect(bindingsTab.getAttribute('aria-selected')).toBe('true');
      expect(screen.getByText('Usuarios vinculados directamente')).toBeDefined();
      expect(screen.getByText('Ana Torres')).toBeDefined();
      expect(screen.getByText('Cohortes vinculadas')).toBeDefined();
      expect(screen.getByText('Cohorte Ventas')).toBeDefined();
    });
  });
});
