import { useState, useMemo, useCallback } from 'react';
import { useParams } from 'wouter';
import {
  useCheckSeatLicenseDependencies,
  useSeatLicenseDetail,
  useSeatLicenseBind,
  useSeatLicenseRevokeSeat,
} from '../../hooks/queries/useSeatLicenseQueries';
import { useToast } from '../../components/ui/Toast';

const DEFAULT_PER_PAGE = 20;

const INITIAL_USAGE_FILTERS = {
  page: 0,
  perpage: DEFAULT_PER_PAGE,
  seatstate: '',
  courseid: 0,
  cohortid: 0,
  allocsource: '',
  search: '',
};

/**
 * Normalizes a list of entity identifiers into unique positive integers.
 *
 * @param {Array<number|string>} targetIds
 * @returns {number[]}
 */
function normalizeTargetIds(targetIds) {
  if (!Array.isArray(targetIds)) return [];
  const unique = new Set();
  for (const raw of targetIds) {
    const num = Number(raw);
    if (Number.isInteger(num) && num > 0) {
      unique.add(num);
    }
  }
  return Array.from(unique);
}

/**
 * State controller for SeatLicenseDetailView and its operational tabs.
 *
 * @param {number|string} [propLicenseId]
 */
export function useSeatLicenseDetailState(propLicenseId) {
  const params = useParams();
  const { addToast } = useToast();

  const licenseId = useMemo(() => {
    const rawId = propLicenseId ?? params?.id ?? params?.licenseId;
    const parsed = Number(rawId);
    return Number.isInteger(parsed) && parsed > 0 ? parsed : 0;
  }, [propLicenseId, params?.id, params?.licenseId]);

  const [activeTab, setActiveTab] = useState('usage');
  const [usageFilters, setUsageFilters] = useState(INITIAL_USAGE_FILTERS);
  const [expandedUserIds, setExpandedUserIds] = useState([]);
  const [bindingModalTarget, setBindingModalTarget] = useState(null);
  const [revokeTarget, setRevokeTarget] = useState(null);
  const [revokeError, setRevokeError] = useState('');

  const {
    data: depData,
    isLoading: depsLoading,
    error: depsError,
  } = useCheckSeatLicenseDependencies();

  const dependencies = useMemo(() => {
    let missing = [];
    if (Array.isArray(depData?.missing) && depData.missing.length > 0) {
      missing = depData.missing;
    } else if (depData && (!depData.installed || !depData.enabled)) {
      missing = ['enrol_seatlicense'];
    }
    return {
      installed: depData?.installed ?? true,
      enabled: depData?.enabled ?? true,
      isReady: !depsLoading && missing.length === 0,
      missing,
      loading: depsLoading,
      error: depsError || null,
    };
  }, [depData, depsLoading, depsError]);

  const queryParams = useMemo(() => ({
    page: usageFilters.page,
    perpage: usageFilters.perpage,
    seatstate: usageFilters.seatstate,
    courseid: usageFilters.courseid,
    cohortid: usageFilters.cohortid,
    allocsource: usageFilters.allocsource,
    search: (usageFilters.search || '').trim(),
  }), [usageFilters]);

  const detailEnabled = licenseId > 0 && !depsLoading && dependencies.missing.length === 0;

  const {
    data: detailData,
    isLoading: detailLoading,
    isFetching: detailFetching,
    error: detailError,
    refetch,
  } = useSeatLicenseDetail(licenseId, queryParams, { enabled: detailEnabled });

  const bindMutation = useSeatLicenseBind();
  const revokeMutation = useSeatLicenseRevokeSeat();

  const license = detailData?.license ?? null;
  const courses = useMemo(() => detailData?.courses ?? [], [detailData?.courses]);
  const users = useMemo(() => detailData?.users ?? [], [detailData?.users]);
  const cohorts = useMemo(() => detailData?.cohorts ?? [], [detailData?.cohorts]);
  const seats = useMemo(() => detailData?.seats ?? [], [detailData?.seats]);
  const totalSeats = detailData?.total ?? 0;

  const setPage = useCallback((nextPage) => {
    const safePage = Math.max(0, Number(nextPage) || 0);
    setUsageFilters((prev) => ({ ...prev, page: safePage }));
  }, []);

  const setPerPage = useCallback((nextPerPage) => {
    const safePerPage = Math.max(1, Number(nextPerPage) || DEFAULT_PER_PAGE);
    setUsageFilters((prev) => ({ ...prev, perpage: safePerPage, page: 0 }));
  }, []);

  const setSeatState = useCallback((seatstate) => {
    setUsageFilters((prev) => ({ ...prev, seatstate: seatstate || '', page: 0 }));
  }, []);

  const setCourseId = useCallback((courseid) => {
    const numeric = Number(courseid);
    setUsageFilters((prev) => ({
      ...prev,
      courseid: Number.isInteger(numeric) && numeric > 0 ? numeric : 0,
      page: 0,
    }));
  }, []);

  const setCohortId = useCallback((cohortid) => {
    const numeric = Number(cohortid);
    setUsageFilters((prev) => ({
      ...prev,
      cohortid: Number.isInteger(numeric) && numeric > 0 ? numeric : 0,
      page: 0,
    }));
  }, []);

  const setAllocSource = useCallback((allocsource) => {
    setUsageFilters((prev) => ({ ...prev, allocsource: allocsource || '', page: 0 }));
  }, []);

  const setSearch = useCallback((search) => {
    setUsageFilters((prev) => ({ ...prev, search: search ?? '', page: 0 }));
  }, []);

  const resetUsageFilters = useCallback(() => {
    setUsageFilters(INITIAL_USAGE_FILTERS);
  }, []);

  const toggleExpandedUser = useCallback((userid) => {
    const numericId = Number(userid);
    if (!numericId) return;
    setExpandedUserIds((prev) => (
      prev.includes(numericId) ? prev.filter((id) => id !== numericId) : [...prev, numericId]
    ));
  }, []);

  const openBindingModal = useCallback((target) => {
    if (target === 'courses' || target === 'users' || target === 'cohorts') {
      setBindingModalTarget(target);
    }
  }, []);

  const closeBindingModal = useCallback(() => {
    setBindingModalTarget(null);
  }, []);

  const handleBindTarget = useCallback(async (target, targetIds) => {
    const cleanIds = normalizeTargetIds(targetIds);
    if (!licenseId || cleanIds.length === 0) return null;

    try {
      const res = await bindMutation.mutateAsync({
        action: 'bind',
        target,
        licenseid: licenseId,
        targetids: cleanIds,
      });

      const affectedUsers = res?.affectedusers ?? 0;
      const affectedAllocs = res?.affectedallocations ?? 0;

      if (target === 'courses') {
        addToast({
          type: 'success',
          title: 'Cursos vinculados a la licencia',
          description: `Se propagaron ${affectedAllocs} asignaciones pendientes de confirmación a ${affectedUsers} usuarios elegibles.`,
        });
      } else if (target === 'users') {
        addToast({
          type: 'success',
          title: 'Usuarios vinculados a la licencia',
          description: `${affectedUsers || cleanIds.length} usuario(s) vinculados • ${affectedAllocs} asignaciones pendientes generadas.`,
        });
      } else {
        addToast({
          type: 'success',
          title: 'Cohortes vinculadas a la licencia',
          description: `${affectedUsers} miembro(s) sincronizados • ${affectedAllocs} asignaciones pendientes generadas.`,
        });
      }

      setBindingModalTarget(null);
      return res;
    } catch (err) {
      addToast({
        type: 'error',
        title: 'Error al vincular',
        description: err?.message || 'No se pudo completar la vinculación con la licencia.',
      });
      return null;
    }
  }, [licenseId, bindMutation, addToast]);

  const handleUnbindTarget = useCallback(async (target, targetIds) => {
    const cleanIds = normalizeTargetIds(targetIds);
    if (!licenseId || cleanIds.length === 0) return null;

    const labelMap = {
      courses: 'Curso desvinculado',
      users: 'Usuario desvinculado',
      cohorts: 'Cohorte desvinculada',
    };

    try {
      const res = await bindMutation.mutateAsync({
        action: 'unbind',
        target,
        licenseid: licenseId,
        targetids: cleanIds,
      });

      const affectedAllocs = res?.affectedallocations ?? 0;
      addToast({
        type: 'info',
        title: labelMap[target] || 'Vínculo eliminado',
        description: affectedAllocs > 0
          ? `Se retiraron ${affectedAllocs} asignaciones pendientes sin confirmar.`
          : (res?.message || 'Vínculo retirado conservando las matrículas ya confirmadas.'),
      });
      return res;
    } catch (err) {
      addToast({
        type: 'error',
        title: 'Error al desvincular',
        description: err?.message || 'No se pudo desvincular el elemento seleccionado.',
      });
      return null;
    }
  }, [licenseId, bindMutation, addToast]);

  const requestRevokeSeat = useCallback((seatHolder, course = null) => {
    if (!seatHolder) return;
    setRevokeError('');
    setRevokeTarget({
      userid: Number(seatHolder.userid),
      fullname: seatHolder.fullname || seatHolder.username || `Usuario #${seatHolder.userid}`,
      email: seatHolder.email || '',
      seatstate: seatHolder.seatstate,
      courseid: course?.courseid ? Number(course.courseid) : 0,
      coursename: course?.coursename || '',
    });
  }, []);

  const cancelRevokeSeat = useCallback(() => {
    setRevokeError('');
    setRevokeTarget(null);
  }, []);

  const confirmRevokeSeat = useCallback(async () => {
    if (!licenseId || !revokeTarget?.userid) return null;
    setRevokeError('');

    try {
      const res = await revokeMutation.mutateAsync({
        licenseid: licenseId,
        userid: revokeTarget.userid,
        courseid: revokeTarget.courseid || 0,
      });

      addToast({
        type: 'success',
        title: 'Asiento revocado',
        description: res?.releasedseat
          ? 'El acceso fue suspendido y se liberó 1 cupo disponible en la licencia sin borrar datos de reportería.'
          : (res?.message || 'Se revocaron las asignaciones pendientes sin borrar datos de reportería.'),
      });

      setRevokeTarget(null);
      return res;
    } catch (err) {
      const message = err?.message || 'No se pudo revocar el asiento solicitado.';
      setRevokeError(message);
      addToast({
        type: 'error',
        title: 'Error al revocar asiento',
        description: message,
      });
      return null;
    }
  }, [licenseId, revokeTarget, revokeMutation, addToast]);

  return {
    licenseId,
    license,
    courses,
    users,
    cohorts,
    seats,
    totalSeats,
    dependencies,
    loading: detailLoading || detailFetching,
    error: detailError || null,
    activeTab,
    setActiveTab,
    usageFilters,
    setPage,
    setPerPage,
    setSeatState,
    setCourseId,
    setCohortId,
    setAllocSource,
    setSearch,
    resetUsageFilters,
    expandedUserIds,
    toggleExpandedUser,
    bindingModalTarget,
    openBindingModal,
    closeBindingModal,
    bindingLoading: bindMutation.isPending,
    handleBindTarget,
    handleUnbindTarget,
    revokeTarget,
    revokeError,
    revoking: revokeMutation.isPending,
    requestRevokeSeat,
    cancelRevokeSeat,
    confirmRevokeSeat,
    refetch,
  };
}
