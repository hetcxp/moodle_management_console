import { useState, useMemo, useCallback } from 'react';
import {
  useCheckSeatLicenseDependencies,
  useSeatLicensesOverview,
  useSeatLicenseAction,
} from '../../hooks/queries/useSeatLicenseQueries';
import { usePermission } from '../../hooks/usePermission';
import { useToast } from '../../components/ui/Toast';

export function useSeatLicensesState() {
  const { addToast } = useToast();
  const hasManagePerm = usePermission('can_config_site');

  const [page, setPage] = useState(0);
  const [perpage, setPerpage] = useState(20);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState(-1);
  const [licensetype, setLicensetype] = useState(-1);
  const [courseid, setCourseid] = useState(0);
  const [cohortid, setCohortid] = useState(0);

  const [formModalOpen, setFormModalOpen] = useState(false);
  const [editingLicense, setEditingLicense] = useState(null);

  const [deleteConfirmOpen, setDeleteConfirmOpen] = useState(false);
  const [licenseToDelete, setLicenseToDelete] = useState(null);
  const [deleteError, setDeleteError] = useState('');

  const {
    data: depData,
    isLoading: depsLoading,
    isError: depsError,
    refetch: refetchDeps,
  } = useCheckSeatLicenseDependencies();

  const deps = useMemo(() => {
    const missing = Array.isArray(depData?.missing) ? depData.missing : [];
    const installed = depData?.installed ?? true;
    const enabled = depData?.enabled ?? true;
    const isReady = Boolean(depData)
      && !depsLoading
      && !depsError
      && missing.length === 0
      && installed !== false
      && enabled !== false;

    return {
      installed,
      enabled,
      missing,
      isReady,
      loading: depsLoading,
    };
  }, [depData, depsLoading, depsError]);

  const overviewParams = useMemo(
    () => ({
      page,
      perpage,
      search: search.trim(),
      status,
      licensetype,
      courseid,
      cohortid,
    }),
    [page, perpage, search, status, licensetype, courseid, cohortid]
  );

  const {
    data: overviewData,
    isLoading: overviewLoading,
    isFetching: overviewFetching,
    error: overviewError,
    refetch,
  } = useSeatLicensesOverview(overviewParams, { enabled: deps.isReady });

  const actionMutation = useSeatLicenseAction();

  const items = useMemo(
    () => (Array.isArray(overviewData?.items) ? overviewData.items : []),
    [overviewData?.items]
  );
  const total = Number(overviewData?.total ?? 0);
  const kpis = overviewData?.kpis ?? null;
  const loading = deps.loading || (deps.isReady && (overviewLoading || overviewFetching));

  const handleSearchChange = useCallback((value) => {
    setSearch(typeof value === 'string' ? value : '');
    setPage(0);
  }, []);

  const handleStatusChange = useCallback((value) => {
    const parsed = Number(value);
    setStatus(Number.isFinite(parsed) ? parsed : -1);
    setPage(0);
  }, []);

  const handleLicenseTypeChange = useCallback((value) => {
    const parsed = Number(value);
    setLicensetype(Number.isFinite(parsed) ? parsed : -1);
    setPage(0);
  }, []);

  const handleCourseIdChange = useCallback((value) => {
    const parsed = Number(value);
    setCourseid(Number.isFinite(parsed) && parsed > 0 ? parsed : 0);
    setPage(0);
  }, []);

  const handleCohortIdChange = useCallback((value) => {
    const parsed = Number(value);
    setCohortid(Number.isFinite(parsed) && parsed > 0 ? parsed : 0);
    setPage(0);
  }, []);

  const handlePerPageChange = useCallback((value) => {
    const parsed = Number(value);
    setPerpage(Number.isFinite(parsed) && parsed > 0 ? parsed : 20);
    setPage(0);
  }, []);

  const handleResetFilters = useCallback(() => {
    setSearch('');
    setStatus(-1);
    setLicensetype(-1);
    setCourseid(0);
    setCohortid(0);
    setPage(0);
  }, []);

  const openCreateModal = useCallback(() => {
    setEditingLicense(null);
    setFormModalOpen(true);
  }, []);

  const openEditModal = useCallback((license) => {
    setEditingLicense(license || null);
    setFormModalOpen(true);
  }, []);

  const closeFormModal = useCallback(() => {
    setFormModalOpen(false);
    setEditingLicense(null);
  }, []);

  const handleSaveLicense = useCallback(async (payload) => {
    const isUpdate = payload?.action === 'update' || Boolean(payload?.licenseid);
    try {
      const res = await actionMutation.mutateAsync(payload);
      addToast({
        title: isUpdate ? 'Licencia actualizada' : 'Licencia creada',
        description: res?.message || (
          isUpdate
            ? 'La licencia por cupos se actualizó correctamente.'
            : 'La licencia por cupos se creó correctamente.'
        ),
        type: 'success',
      });
      closeFormModal();
      refetch();
      return res;
    } catch (err) {
      addToast({
        title: isUpdate ? 'Error al actualizar licencia' : 'Error al crear licencia',
        description: err?.message || 'No se pudo completar la operación sobre la licencia.',
        type: 'error',
      });
      throw err;
    }
  }, [actionMutation, addToast, closeFormModal, refetch]);

  const handleDeleteRequest = useCallback((license) => {
    if (!license) return;
    const consumed = Number(license.consumedseats ?? 0);
    if (consumed > 0) {
      addToast({
        title: 'Eliminación no permitida',
        description: `La licencia "${license.name}" tiene ${consumed} cupo(s) consumidos o en uso y no puede eliminarse.`,
        type: 'error',
      });
      return;
    }
    setDeleteError('');
    setLicenseToDelete(license);
    setDeleteConfirmOpen(true);
  }, [addToast]);

  const closeDeleteConfirm = useCallback(() => {
    setDeleteConfirmOpen(false);
    setLicenseToDelete(null);
    setDeleteError('');
  }, []);

  const handleConfirmDelete = useCallback(async () => {
    if (!licenseToDelete?.id) return;
    try {
      setDeleteError('');
      const res = await actionMutation.mutateAsync({
        action: 'delete',
        licenseid: licenseToDelete.id,
      });
      addToast({
        title: 'Licencia eliminada',
        description: res?.message || `La licencia "${licenseToDelete.name}" fue eliminada correctamente.`,
        type: 'success',
      });
      closeDeleteConfirm();
      refetch();
    } catch (err) {
      const msg = err?.message || 'No se pudo eliminar la licencia por cupos.';
      setDeleteError(msg);
      addToast({
        title: 'Error al eliminar licencia',
        description: msg,
        type: 'error',
      });
    }
  }, [licenseToDelete, actionMutation, addToast, closeDeleteConfirm, refetch]);

  return {
    deps,
    items,
    total,
    kpis,
    loading,
    overviewError,
    hasManagePerm,
    page,
    perpage,
    search,
    status,
    licensetype,
    courseid,
    cohortid,
    formModalOpen,
    editingLicense,
    deleteConfirmOpen,
    licenseToDelete,
    deleteError,
    saving: actionMutation.isPending,
    deleteLoading: actionMutation.isPending,
    setPage,
    setPerpage: handlePerPageChange,
    setSearch: handleSearchChange,
    setStatus: handleStatusChange,
    setLicensetype: handleLicenseTypeChange,
    setCourseid: handleCourseIdChange,
    setCohortid: handleCohortIdChange,
    handleSearchChange,
    handleStatusChange,
    handleLicenseTypeChange,
    handleCourseIdChange,
    handleCohortIdChange,
    handleResetFilters,
    openCreateModal,
    openEditModal,
    closeFormModal,
    handleSaveLicense,
    handleDeleteRequest,
    closeDeleteConfirm,
    handleConfirmDelete,
    refetch,
    refetchDeps,
  };
}
