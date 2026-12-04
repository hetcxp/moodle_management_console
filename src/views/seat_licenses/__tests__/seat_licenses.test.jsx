import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '../../../components/ui/Toast';
import { HelpProvider } from '../../../context/HelpContext';
import { SeatLicensesView } from '../../SeatLicensesView';
import { SeatLicenseDetailView } from '../../SeatLicenseDetailView';
import * as seatLicenseQueries from '../../../hooks/queries/useSeatLicenseQueries';
import * as courseQueries from '../../../hooks/queries/useCourseQueries';
import { AdminerApi } from '../../../services/adminer-api';

vi.mock('../../../services/adminer-api', () => ({
  AdminerApi: {
    getCourses: vi.fn(),
    getUsers: vi.fn(),
    getCohorts: vi.fn(),
  },
}));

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
    vi.mocked(AdminerApi.getCourses).mockResolvedValue({ courses: [], totalcount: 0 });
    vi.mocked(courseQueries.useCourses).mockReturnValue({
      data: { courses: [] },
      isLoading: false,
    });
    vi.mocked(AdminerApi.getUsers).mockResolvedValue({ users: [], totalcount: 0 });
    vi.mocked(AdminerApi.getCohorts).mockResolvedValue({ cohorts: [], totalcount: 0 });
    vi.mocked(seatLicenseQueries.useSeatLicenseAction).mockReturnValue({
      mutateAsync: vi.fn().mockResolvedValue({ success: true }),
      isPending: false,
    });
    vi.mocked(seatLicenseQueries.useSeatLicenseBind).mockReturnValue({
      mutateAsync: vi.fn().mockResolvedValue({ success: true }),
      isPending: false,
    });
    vi.mocked(seatLicenseQueries.useSeatLicenseRevokeSeat).mockReturnValue({
      mutateAsync: vi.fn().mockResolvedValue({ success: true }),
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

    it('crea, edita y solicita eliminar licencia sin consumo desde SeatLicenseFormView y ConfirmDialog', async () => {
      const actionMutateAsync = vi.fn().mockResolvedValue({ success: true, message: 'OK' });
      vi.mocked(seatLicenseQueries.useSeatLicenseAction).mockReturnValue({
        mutateAsync: actionMutateAsync,
        isPending: false,
      });

      render(<SeatLicensesView onNavigateToDetail={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      // 1. Crear nueva licencia en subvista dedicada
      fireEvent.click(screen.getByRole('button', { name: /Nueva licencia/i }));
      expect(screen.queryByRole('dialog')).toBeNull();
      expect(screen.getByRole('heading', { name: 'Nueva Licencia por Cupos' })).toBeDefined();
      expect(screen.getByText('Identidad y Capacidad')).toBeDefined();
      expect(screen.getByText('Vigencia y Reglas de Activación')).toBeDefined();
      expect(screen.getByText('Cursos Iniciales')).toBeDefined();
      expect(screen.getByText('Resumen en vivo')).toBeDefined();

      fireEvent.change(screen.getByLabelText(/Nombre de la licencia/i), {
        target: { value: 'Licencia Ventas Q2' },
      });
      fireEvent.change(screen.getByLabelText(/Referencia externa/i), {
        target: { value: 'OC-2026-99' },
      });
      fireEvent.change(screen.getByLabelText(/Tipo de licencia/i), {
        target: { value: '1' },
      });
      fireEvent.change(screen.getByLabelText(/Total de cupos/i), {
        target: { value: '25' },
      });
      fireEvent.change(screen.getByLabelText(/Duración en días desde confirmación/i), {
        target: { value: '60' },
      });

      expect(screen.getByText('25 cupos')).toBeDefined();
      expect(screen.getByText('Duración: 60 días')).toBeDefined();

      fireEvent.click(screen.getByRole('button', { name: 'Crear licencia' }));

      await waitFor(() => {
        expect(actionMutateAsync).toHaveBeenCalledWith({
          action: 'create',
          name: 'Licencia Ventas Q2',
          reference: 'OC-2026-99',
          licensetype: 1,
          allocations: 25,
          validfrom: 0,
          expiresafter: 0,
          validlengthdays: 60,
          cutoffdate: 0,
          status: 1,
          courseids: [],
        });
      });

      await waitFor(() => {
        expect(screen.getByRole('heading', { name: 'Licencias por Cupos' })).toBeDefined();
      });

      // 2. Editar licencia existente con cupos consumidos (tipo bloqueado) en subvista dedicada
      fireEvent.click(screen.getByRole('button', { name: 'Editar licencia Licencia Corporativa 2026' }));
      expect(screen.queryByRole('dialog')).toBeNull();
      expect(screen.getByRole('heading', { name: 'Editar licencia: Licencia Corporativa 2026' })).toBeDefined();
      expect(screen.getByLabelText(/Tipo de licencia/i).disabled).toBe(true);
      expect(screen.getByText('3 cursos vinculados actualmente')).toBeDefined();

      fireEvent.change(screen.getByLabelText(/Nombre de la licencia/i), {
        target: { value: 'Licencia Corporativa Editada' },
      });
      fireEvent.change(screen.getByLabelText(/Total de cupos/i), {
        target: { value: '40' },
      });
      fireEvent.change(screen.getByLabelText(/Duración en días desde confirmación/i), {
        target: { value: '120' },
      });

      fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }));

      await waitFor(() => {
        expect(actionMutateAsync).toHaveBeenCalledWith({
          action: 'update',
          licenseid: 11,
          name: 'Licencia Corporativa Editada',
          reference: 'CORP-2026',
          licensetype: -1,
          allocations: 40,
          validfrom: 0,
          expiresafter: 0,
          validlengthdays: 120,
          cutoffdate: 0,
          status: 1,
        });
      });

      await waitFor(() => {
        expect(screen.getByRole('heading', { name: 'Licencias por Cupos' })).toBeDefined();
      });

      // 3. Abrir diálogo de eliminar licencia sin consumo y confirmar
      fireEvent.click(screen.getByRole('button', { name: 'Eliminar licencia Licencia Onboarding' }));
      const deleteDialog = screen.getByRole('dialog');
      expect(within(deleteDialog).getByText('Eliminar Licencia por Cupos')).toBeDefined();
      expect(within(deleteDialog).getByText(/Licencia Onboarding/i)).toBeDefined();

      fireEvent.click(within(deleteDialog).getByRole('button', { name: 'Eliminar Licencia' }));

      await waitFor(() => {
        expect(actionMutateAsync).toHaveBeenCalledWith({
          action: 'delete',
          licenseid: 12,
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });

    it('permite volver o cancelar desde SeatLicenseFormView sin mutar y valida accesibilidad de errores', async () => {
      const actionMutateAsync = vi.fn().mockResolvedValue({ success: true });
      vi.mocked(seatLicenseQueries.useSeatLicenseAction).mockReturnValue({
        mutateAsync: actionMutateAsync,
        isPending: false,
      });
      vi.mocked(courseQueries.useCourses).mockReturnValue({
        data: {
          courses: [
            { id: 501, fullname: 'Curso Inducción', shortname: 'IND-501' },
          ],
        },
        isLoading: false,
      });

      render(<SeatLicensesView onNavigateToDetail={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      // Abrir creación y probar validación con nombre vacío
      fireEvent.click(screen.getByRole('button', { name: /Nueva licencia/i }));
      fireEvent.click(screen.getByRole('button', { name: 'Crear licencia' }));

      const alertBanner = screen.getByRole('alert');
      expect(alertBanner.textContent).toContain('El nombre de la licencia es obligatorio.');
      expect(screen.getByLabelText(/Nombre de la licencia/i).getAttribute('aria-invalid')).toBe('true');
      expect(actionMutateAsync).not.toHaveBeenCalled();

      // Cancelar vuelve al listado
      fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
      expect(screen.getByRole('heading', { name: 'Licencias por Cupos' })).toBeDefined();

      // Abrir nuevamente y volver desde botón Volver de cabecera
      fireEvent.click(screen.getByRole('button', { name: /Nueva licencia/i }));
      fireEvent.click(screen.getByRole('button', { name: 'Volver' }));
      expect(screen.getByRole('heading', { name: 'Licencias por Cupos' })).toBeDefined();

      // Volver a abrir, seleccionar curso inicial y validar regla de fechas
      fireEvent.click(screen.getByRole('button', { name: /Nueva licencia/i }));
      fireEvent.change(screen.getByLabelText(/Nombre de la licencia/i), {
        target: { value: 'Licencia Demo' },
      });

      fireEvent.click(screen.getByRole('button', { name: /Curso Inducción/i }));
      expect(screen.getByText('1 curso seleccionado')).toBeDefined();

      fireEvent.change(screen.getByLabelText(/Válida desde/i), {
        target: { value: '2026-06-15' },
      });
      fireEvent.change(screen.getByLabelText(/Fecha límite de activación/i), {
        target: { value: '2026-06-01' },
      });
      fireEvent.click(screen.getByRole('button', { name: 'Crear licencia' }));

      expect(screen.getByRole('alert').textContent).toContain(
        'La fecha límite de activación no puede ser anterior a la fecha de inicio.'
      );
      expect(screen.getByLabelText(/Fecha límite de activación/i).getAttribute('aria-invalid')).toBe('true');

      // Corregir fecha límite y guardar con curso inicial
      fireEvent.change(screen.getByLabelText(/Fecha límite de activación/i), {
        target: { value: '2026-06-30' },
      });
      fireEvent.click(screen.getByRole('button', { name: 'Crear licencia' }));

      await waitFor(() => {
        expect(actionMutateAsync).toHaveBeenCalledWith(
          expect.objectContaining({
            action: 'create',
            name: 'Licencia Demo',
            courseids: [501],
          })
        );
      });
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

    it('vincula y desvincula cursos en SeatLicenseCoursesTab invocando bindSeatLicense', async () => {
      const bindMutateAsync = vi.fn().mockResolvedValue({
        success: true,
        affectedallocations: 2,
        affectedusers: 1,
      });
      vi.mocked(seatLicenseQueries.useSeatLicenseBind).mockReturnValue({
        mutateAsync: bindMutateAsync,
        isPending: false,
      });
      vi.mocked(AdminerApi.getCourses).mockResolvedValue({
        courses: [
          { id: 103, fullname: 'Curso Nuevo', shortname: 'NEW-103' },
        ],
        totalcount: 1,
      });

      render(<SeatLicenseDetailView id={11} onBack={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      fireEvent.click(screen.getByRole('tab', { name: /Cursos vinculados/i }));
      fireEvent.click(screen.getByRole('button', { name: /Vincular cursos/i }));

      const selectorDialog = screen.getByRole('dialog');
      expect(within(selectorDialog).getByText('Vincular cursos a la licencia')).toBeDefined();

      const courseItem = await within(selectorDialog).findByText('Curso Nuevo', {}, { timeout: 2000 });
      fireEvent.click(courseItem.closest('button'));
      fireEvent.click(within(selectorDialog).getByRole('button', { name: /Aceptar Selección \(1\)/i }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'bind',
          target: 'courses',
          licenseid: 11,
          targetids: [103],
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });

      // Desvincular curso existente
      fireEvent.click(screen.getByTitle('Desvincular Curso Seguridad'));
      const confirmDialog = screen.getByRole('dialog');
      expect(within(confirmDialog).getByText('Desvincular curso de la licencia')).toBeDefined();
      fireEvent.click(within(confirmDialog).getByRole('button', { name: 'Desvincular' }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'unbind',
          target: 'courses',
          licenseid: 11,
          targetids: [101],
        });
      });
    });

    it('vincula y desvincula usuarios y cohortes en SeatLicenseBindingsTab invocando bindSeatLicense', async () => {
      const bindMutateAsync = vi.fn().mockResolvedValue({
        success: true,
        affectedallocations: 1,
        affectedusers: 1,
      });
      vi.mocked(seatLicenseQueries.useSeatLicenseBind).mockReturnValue({
        mutateAsync: bindMutateAsync,
        isPending: false,
      });
      vi.mocked(AdminerApi.getUsers).mockResolvedValue({
        users: [
          { id: 202, fullname: 'Carlos Ruiz', email: 'carlos@example.com' },
        ],
        totalcount: 1,
      });
      vi.mocked(AdminerApi.getCohorts).mockResolvedValue({
        cohorts: [
          { id: 302, name: 'Cohorte Soporte', idnumber: 'SUP-02', memberscount: 8 },
        ],
        totalcount: 1,
      });

      render(<SeatLicenseDetailView id={11} onBack={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      fireEvent.click(screen.getByRole('tab', { name: /Usuarios y cohortes/i }));

      // 1. Vincular usuarios
      fireEvent.click(screen.getByRole('button', { name: /Vincular usuarios/i }));
      const usersDialog = screen.getByRole('dialog');
      expect(within(usersDialog).getByText('Vincular usuarios a la licencia')).toBeDefined();

      const userItem = await within(usersDialog).findByText('Carlos Ruiz', {}, { timeout: 2000 });
      fireEvent.click(userItem.closest('button'));
      fireEvent.click(within(usersDialog).getByRole('button', { name: /Aceptar Selección \(1\)/i }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'bind',
          target: 'users',
          licenseid: 11,
          targetids: [202],
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });

      // 2. Vincular cohortes
      fireEvent.click(screen.getByRole('button', { name: /Vincular cohortes/i }));
      const cohortsDialog = screen.getByRole('dialog');
      expect(within(cohortsDialog).getByText('Vincular cohortes a la licencia')).toBeDefined();

      const cohortItem = await within(cohortsDialog).findByText('Cohorte Soporte', {}, { timeout: 2000 });
      fireEvent.click(cohortItem.closest('button'));
      fireEvent.click(within(cohortsDialog).getByRole('button', { name: /Aceptar Selección \(1\)/i }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'bind',
          target: 'cohorts',
          licenseid: 11,
          targetids: [302],
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });

      // 3. Desvincular usuario directo
      fireEvent.click(screen.getByTitle('Desvincular a Ana Torres'));
      const unbindUserDialog = screen.getByRole('dialog');
      expect(within(unbindUserDialog).getByText('Desvincular usuario de la licencia')).toBeDefined();
      fireEvent.click(within(unbindUserDialog).getByRole('button', { name: 'Desvincular' }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'unbind',
          target: 'users',
          licenseid: 11,
          targetids: [201],
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });

      // 4. Desvincular cohorte
      fireEvent.click(screen.getByTitle('Desvincular cohorte Cohorte Ventas'));
      const unbindCohortDialog = screen.getByRole('dialog');
      expect(within(unbindCohortDialog).getByText('Desvincular cohorte de la licencia')).toBeDefined();
      fireEvent.click(within(unbindCohortDialog).getByRole('button', { name: 'Desvincular' }));

      await waitFor(() => {
        expect(bindMutateAsync).toHaveBeenCalledWith({
          action: 'unbind',
          target: 'cohorts',
          licenseid: 11,
          targetids: [301],
        });
      });
    });

    it('revoca un asiento en SeatLicenseUsageTab para una licencia Reusable tras confirmar en ConfirmDialog', async () => {
      const revokeMutateAsync = vi.fn().mockResolvedValue({
        success: true,
        releasedseat: 1,
      });
      vi.mocked(seatLicenseQueries.useSeatLicenseRevokeSeat).mockReturnValue({
        mutateAsync: revokeMutateAsync,
        isPending: false,
      });

      render(<SeatLicenseDetailView id={11} onBack={vi.fn()} />, {
        wrapper: createWrapper(),
      });

      fireEvent.click(screen.getByRole('button', { name: /Revocar asiento/i }));

      const revokeDialog = screen.getByRole('dialog');
      expect(within(revokeDialog).getByText('Revocar asiento de licencia')).toBeDefined();
      expect(within(revokeDialog).getByText(/Ana Torres/i)).toBeDefined();

      fireEvent.click(within(revokeDialog).getByRole('button', { name: 'Revocar asiento' }));

      await waitFor(() => {
        expect(revokeMutateAsync).toHaveBeenCalledWith({
          licenseid: 11,
          userid: 201,
          courseid: 0,
        });
      });

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });
  });
});
