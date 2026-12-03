import React, { useState, useMemo } from 'react';
import { Link } from 'wouter';
import { FilterBar } from '../../components/FilterBar';
import { DataTablePagination } from '../../components/datatable/DataTablePagination';
import { ConfirmDialog } from '../../components/ConfirmDialog';
import { LicensedActionButton } from '../../components/PermissionGate';
import { Badge } from '../../components/ui/Badge';
import { Card } from '../../components/ui/Card';
import { formatDate } from '../../lib/utils';
import {
  Users,
  Mail,
  ChevronDown,
  ChevronRight,
  Ban,
  BookOpen,
  CheckCircle2,
  Clock,
  AlertCircle,
} from 'lucide-react';

function renderSeatStateBadge(seatstate) {
  switch (seatstate) {
    case 'in_use':
      return <Badge variant="success">En uso (1 cupo)</Badge>;
    case 'pending':
      return <Badge variant="warning">Pendiente de confirmar (0 cupos)</Badge>;
    case 'expired':
      return <Badge variant="secondary">Expirado</Badge>;
    case 'revoked':
      return <Badge variant="destructive">Revocado</Badge>;
    default:
      return <Badge variant="outline">{seatstate || 'Desconocido'}</Badge>;
  }
}

function renderCourseStateBadge(state) {
  switch (state) {
    case 'in_use':
      return <Badge variant="success" className="text-[11px]">En uso</Badge>;
    case 'allocated':
      return <Badge variant="warning" className="text-[11px]">Pendiente de confirmar</Badge>;
    case 'expired':
      return <Badge variant="secondary" className="text-[11px]">Expirado</Badge>;
    case 'revoked':
      return <Badge variant="destructive" className="text-[11px]">Revocado</Badge>;
    default:
      return <Badge variant="outline" className="text-[11px]">{state || 'Desconocido'}</Badge>;
  }
}

function renderOriginBadge(seat) {
  if (seat.allocsource === 'user') {
    return <Badge variant="secondary">Usuario directo</Badge>;
  }
  const label = seat.cohortname ? `Cohorte: ${seat.cohortname}` : 'Cohorte';
  return <Badge variant="outline">{label}</Badge>;
}

/**
 * Operational usage tab showing per-holder seat states, binding origin, and expandable course progress.
 *
 * @param {Object} props
 */
export function SeatLicenseUsageTab({
  license,
  seats = [],
  total = 0,
  courses = [],
  cohorts = [],
  loading = false,
  revoking = false,
  filters = {},
  onPageChange,
  onSeatStateChange,
  onAllocSourceChange,
  onCourseIdChange,
  onCohortIdChange,
  onSearchChange,
  onResetFilters,
  onRefresh,
  expandedUserIds: expandedUserIdsProp,
  onToggleExpand,
  revokeTarget: revokeTargetProp,
  revokeError = '',
  onRequestRevokeSeat,
  onCancelRevokeSeat,
  onConfirmRevokeSeat,
}) {
  const [localExpandedIds, setLocalExpandedIds] = useState([]);
  const [localRevokeTarget, setLocalRevokeTarget] = useState(null);

  const expandedUserIds = expandedUserIdsProp !== undefined ? expandedUserIdsProp : localExpandedIds;
  const revokeTarget = revokeTargetProp !== undefined ? revokeTargetProp : localRevokeTarget;

  const isReusable = Number(license?.licensetype) === 1;
  const page = Number(filters.page ?? 0);
  const perPage = Number(filters.perpage ?? 20) || 20;
  const totalPages = Math.max(1, Math.ceil(total / perPage));

  const handleToggleExpand = (userid) => {
    if (onToggleExpand) {
      onToggleExpand(userid);
      return;
    }
    const uid = Number(userid);
    setLocalExpandedIds((prev) => (
      prev.includes(uid) ? prev.filter((id) => id !== uid) : [...prev, uid]
    ));
  };

  const handleOpenRevoke = (seat) => {
    if (onRequestRevokeSeat) {
      onRequestRevokeSeat(seat);
      return;
    }
    setLocalRevokeTarget({
      userid: Number(seat.userid),
      fullname: seat.fullname || seat.username || `Usuario #${seat.userid}`,
      email: seat.email || '',
      seatstate: seat.seatstate,
      courseid: 0,
      coursename: '',
    });
  };

  const handleCloseRevoke = () => {
    if (onCancelRevokeSeat) {
      onCancelRevokeSeat();
      return;
    }
    setLocalRevokeTarget(null);
  };

  const handleConfirmRevoke = async () => {
    if (onConfirmRevokeSeat) {
      await onConfirmRevokeSeat(revokeTarget);
      return;
    }
    setLocalRevokeTarget(null);
  };

  const filterControls = useMemo(() => {
    const items = [
      {
        id: 'seatstate',
        label: 'Estado del asiento',
        value: filters.seatstate ?? '',
        onChange: (val) => onSeatStateChange?.(val),
        options: [
          { value: '', label: 'Estado: Todos' },
          { value: 'in_use', label: 'En uso' },
          { value: 'pending', label: 'Pendiente de confirmar' },
          { value: 'expired', label: 'Expirado' },
          { value: 'revoked', label: 'Revocado' },
        ],
      },
      {
        id: 'allocsource',
        label: 'Vía de vínculo',
        value: filters.allocsource ?? '',
        onChange: (val) => onAllocSourceChange?.(val),
        options: [
          { value: '', label: 'Vínculo: Todos' },
          { value: 'user', label: 'Directo usuario' },
          { value: 'cohort', label: 'Cohorte' },
        ],
      },
      {
        id: 'courseid',
        label: 'Curso vinculado',
        value: String(filters.courseid ?? 0),
        onChange: (val) => onCourseIdChange?.(Number(val) || 0),
        options: [
          { value: '0', label: 'Curso: Todos' },
          ...courses.map((c) => ({
            value: String(c.courseid),
            label: c.fullname,
          })),
        ],
      },
    ];

    if (cohorts.length > 0) {
      items.push({
        id: 'cohortid',
        label: 'Cohorte vinculada',
        value: String(filters.cohortid ?? 0),
        onChange: (val) => onCohortIdChange?.(Number(val) || 0),
        options: [
          { value: '0', label: 'Cohorte: Todas' },
          ...cohorts.map((ch) => ({
            value: String(ch.cohortid),
            label: ch.name,
          })),
        ],
      });
    }

    return items;
  }, [
    filters.seatstate,
    filters.allocsource,
    filters.courseid,
    filters.cohortid,
    courses,
    cohorts,
    onSeatStateChange,
    onAllocSourceChange,
    onCourseIdChange,
    onCohortIdChange,
  ]);

  const hasActiveFilters = Boolean(
    filters.seatstate
    || filters.allocsource
    || (filters.courseid && Number(filters.courseid) > 0)
    || (filters.cohortid && Number(filters.cohortid) > 0)
    || (filters.search && filters.search.trim() !== '')
  );

  const getRevokeDisabledReason = (seat) => {
    if (seat.seatstate === 'in_use' && !isReusable) {
      return 'Las licencias estándar en uso no permiten revocar el asiento.';
    }
    if (seat.seatstate === 'expired') {
      return 'El asiento ya expiró y no requiere revocación.';
    }
    if (seat.seatstate === 'revoked') {
      return 'El asiento ya fue revocado.';
    }
    return '';
  };

  const revokeDescription = revokeTarget
    ? (revokeTarget.seatstate === 'in_use'
      ? `¿Confirmas revocar el asiento activo de "${revokeTarget.fullname}"? Esta acción suspende su acceso en los cursos vinculados y libera 1 cupo disponible en la licencia, sin borrar calificaciones, finalizaciones ni datos de reportería.`
      : `¿Confirmas revocar las asignaciones pendientes de confirmar de "${revokeTarget.fullname}"? El usuario dejará de ser elegible para activar esta licencia y no se borrarán datos de reportería.`)
    : '';

  return (
    <div className="space-y-4">
      <FilterBar
        searchValue={filters.search ?? ''}
        onSearchChange={onSearchChange}
        searchPlaceholder="Buscar titular por nombre o email..."
        totalCount={total}
        filters={filterControls}
        onRefresh={onRefresh}
        loading={loading}
        className="mb-0"
      />

      {seats.length === 0 ? (
        <Card className="p-8 text-center border-dashed">
          <Users className="h-9 w-9 text-muted-foreground mx-auto mb-3 opacity-50" />
          <h3 className="text-sm font-semibold text-foreground">
            {hasActiveFilters
              ? 'No se encontraron titulares con los filtros aplicados'
              : 'Aún no hay titulares asignados a esta licencia'}
          </h3>
          <p className="text-xs text-muted-foreground mt-1 max-w-md mx-auto">
            {hasActiveFilters
              ? 'Prueba ajustando el estado del asiento, la vía de vínculo, el curso o el término de búsqueda.'
              : 'Vincula cursos y usuarios o cohortes desde las pestañas correspondientes para generar asignaciones pendientes de confirmación.'}
          </p>
          {hasActiveFilters && onResetFilters && (
            <button
              type="button"
              onClick={onResetFilters}
              className="mt-4 inline-flex items-center px-3 py-1.5 rounded-lg border border-border text-xs font-medium text-foreground hover:bg-muted/50 transition-colors"
            >
              Limpiar filtros
            </button>
          )}
        </Card>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm border-collapse" aria-busy={loading}>
              <caption className="sr-only">
                Titulares de asiento de la licencia {license?.name || ''}
              </caption>
              <thead>
                <tr className="bg-muted/40 border-b border-border text-xs uppercase tracking-wider text-muted-foreground font-semibold">
                  <th scope="col" className="w-10 px-3 py-3.5 text-center">
                    <span className="sr-only">Expandir detalle</span>
                  </th>
                  <th scope="col" className="px-4 py-3.5">Estudiante</th>
                  <th scope="col" className="px-4 py-3.5">Vía de vínculo</th>
                  <th scope="col" className="px-4 py-3.5">Estado del asiento</th>
                  <th scope="col" className="px-4 py-3.5">Cursos activados</th>
                  <th scope="col" className="px-4 py-3.5 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border/70">
                {seats.map((seat) => {
                  const uid = Number(seat.userid);
                  const isExpanded = expandedUserIds.includes(uid);
                  const holderCourses = Array.isArray(seat.courses) ? seat.courses : [];
                  const activated = seat.activatedcourses ?? 0;
                  const totalCourses = seat.totalcourses ?? holderCourses.length;
                  const avgProgress = Math.max(0, Math.min(100, Number(seat.progress ?? 0)));
                  const canRevoke = seat.seatstate === 'pending' || (isReusable && seat.seatstate === 'in_use');
                  const disabledReason = getRevokeDisabledReason(seat);
                  const detailRowId = `seat-holder-courses-${uid}`;

                  return (
                    <React.Fragment key={uid}>
                      <tr className="hover:bg-muted/25 transition-colors">
                        <td className="px-3 py-3.5 text-center align-middle">
                          <button
                            type="button"
                            onClick={() => handleToggleExpand(uid)}
                            aria-expanded={isExpanded}
                            aria-controls={detailRowId}
                            aria-label={
                              isExpanded
                                ? `Ocultar cursos de ${seat.fullname}`
                                : `Ver cursos de ${seat.fullname}`
                            }
                            title={isExpanded ? 'Ocultar detalle por curso' : 'Ver detalle por curso'}
                            className="inline-flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground hover:text-foreground hover:bg-muted transition-colors"
                          >
                            {isExpanded
                              ? <ChevronDown className="h-4 w-4" aria-hidden="true" />
                              : <ChevronRight className="h-4 w-4" aria-hidden="true" />}
                          </button>
                        </td>

                        <td className="px-4 py-3.5">
                          <div className="flex items-center gap-3">
                            <div className="flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 font-bold text-primary text-xs shrink-0 uppercase">
                              {seat.fullname ? seat.fullname.charAt(0) : 'U'}
                            </div>
                            <div className="min-w-0">
                              <Link
                                href={`/users/${uid}`}
                                className="font-semibold text-foreground hover:text-primary hover:underline transition-colors block truncate"
                              >
                                {seat.fullname}
                              </Link>
                              <div className="text-xs text-muted-foreground flex items-center gap-1 truncate">
                                <Mail className="h-3 w-3 shrink-0 opacity-70" aria-hidden="true" />
                                <span className="truncate">{seat.email || seat.username}</span>
                              </div>
                            </div>
                          </div>
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap">
                          {renderOriginBadge(seat)}
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap">
                          <div className="space-y-1">
                            {renderSeatStateBadge(seat.seatstate)}
                            {seat.timeexpires > 0 && seat.seatstate === 'in_use' && (
                              <div className="text-[11px] text-muted-foreground flex items-center gap-1">
                                <Clock className="h-3 w-3 shrink-0" aria-hidden="true" />
                                <span>Vence: {formatDate(seat.timeexpires)}</span>
                              </div>
                            )}
                          </div>
                        </td>

                        <td className="px-4 py-3.5 min-w-[190px]">
                          <div className="space-y-1.5">
                            <div className="flex items-center justify-between text-xs">
                              <span className="font-semibold text-foreground">
                                {activated} de {totalCourses} confirmados
                              </span>
                              <span className="text-muted-foreground font-medium">
                                {avgProgress}%
                              </span>
                            </div>
                            <div
                              role="progressbar"
                              aria-valuenow={avgProgress}
                              aria-valuemin={0}
                              aria-valuemax={100}
                              aria-label={`Avance promedio de ${seat.fullname}: ${avgProgress}%`}
                              className="h-1.5 w-full rounded-full bg-muted overflow-hidden"
                            >
                              <div
                                className={`h-full rounded-full transition-all duration-300 ${
                                  avgProgress >= 100
                                    ? 'bg-emerald-500'
                                    : avgProgress > 0
                                      ? 'bg-primary'
                                      : 'bg-muted-foreground/30'
                                }`}
                                style={{ width: `${avgProgress}%` }}
                              />
                            </div>
                          </div>
                        </td>

                        <td className="px-4 py-3.5 text-right whitespace-nowrap">
                          <LicensedActionButton
                            variant="outline"
                            size="sm"
                            disabled={!canRevoke || revoking}
                            disabledReason={disabledReason}
                            title={
                              canRevoke
                                ? 'Revocar asiento'
                                : disabledReason
                            }
                            onClick={() => handleOpenRevoke(seat)}
                            className={
                              canRevoke
                                ? 'text-destructive border-destructive/30 hover:bg-destructive/10 hover:text-destructive text-xs'
                                : 'text-xs'
                            }
                          >
                            <Ban className="h-3.5 w-3.5 mr-1.5" aria-hidden="true" />
                            Revocar asiento
                          </LicensedActionButton>
                        </td>
                      </tr>

                      {isExpanded && (
                        <tr id={detailRowId} className="bg-muted/20">
                          <td colSpan={6} className="px-4 py-4 sm:px-8">
                            <div className="rounded-xl border border-border/80 bg-card overflow-hidden">
                              <div className="px-4 py-2.5 bg-muted/40 border-b border-border/70 flex items-center justify-between">
                                <span className="text-xs font-semibold text-foreground flex items-center gap-1.5">
                                  <BookOpen className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
                                  Detalle de cursos vinculados para {seat.fullname}
                                </span>
                                <span className="text-[11px] text-muted-foreground">
                                  {holderCourses.length} {holderCourses.length === 1 ? 'curso' : 'cursos'}
                                </span>
                              </div>

                              {holderCourses.length === 0 ? (
                                <div className="p-4 text-xs text-muted-foreground text-center">
                                  No hay asignaciones de cursos registradas para este titular.
                                </div>
                              ) : (
                                <div className="overflow-x-auto">
                                  <table className="w-full text-left text-xs">
                                    <thead>
                                      <tr className="border-b border-border/60 text-[11px] uppercase tracking-wider text-muted-foreground bg-muted/20">
                                        <th scope="col" className="px-4 py-2.5">Curso</th>
                                        <th scope="col" className="px-4 py-2.5">Estado</th>
                                        <th scope="col" className="px-4 py-2.5">Avance</th>
                                        <th scope="col" className="px-4 py-2.5">Asignado</th>
                                        <th scope="col" className="px-4 py-2.5">Confirmado</th>
                                        <th scope="col" className="px-4 py-2.5">Vencimiento</th>
                                      </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/50">
                                      {holderCourses.map((course) => {
                                        const courseProgress = Math.max(0, Math.min(100, Number(course.progress ?? 0)));
                                        return (
                                          <tr key={course.allocid || course.courseid} className="hover:bg-muted/20">
                                            <td className="px-4 py-2.5">
                                              <Link
                                                href={`/courses/${course.courseid}`}
                                                className="font-semibold text-foreground hover:text-primary hover:underline transition-colors block"
                                              >
                                                {course.coursename}
                                              </Link>
                                              <span className="text-[11px] font-mono text-muted-foreground">
                                                {course.shortname}
                                              </span>
                                            </td>
                                            <td className="px-4 py-2.5 whitespace-nowrap">
                                              {renderCourseStateBadge(course.state)}
                                            </td>
                                            <td className="px-4 py-2.5 min-w-[140px]">
                                              <div className="flex items-center gap-2">
                                                <div
                                                  role="progressbar"
                                                  aria-valuenow={courseProgress}
                                                  aria-valuemin={0}
                                                  aria-valuemax={100}
                                                  aria-label={`Avance en ${course.coursename}: ${courseProgress}%`}
                                                  className="h-1.5 flex-1 rounded-full bg-muted overflow-hidden"
                                                >
                                                  <div
                                                    className={`h-full rounded-full ${
                                                      courseProgress >= 100
                                                        ? 'bg-emerald-500'
                                                        : courseProgress > 0
                                                          ? 'bg-primary'
                                                          : 'bg-muted-foreground/30'
                                                    }`}
                                                    style={{ width: `${courseProgress}%` }}
                                                  />
                                                </div>
                                                <span className="font-semibold text-foreground w-9 text-right">
                                                  {courseProgress}%
                                                </span>
                                              </div>
                                              {course.totalactivities > 0 && (
                                                <div className="text-[10px] text-muted-foreground mt-0.5 flex items-center gap-1">
                                                  {course.coursecompleted
                                                    ? <CheckCircle2 className="h-3 w-3 text-emerald-500" aria-hidden="true" />
                                                    : <AlertCircle className="h-3 w-3 text-muted-foreground/60" aria-hidden="true" />}
                                                  <span>
                                                    {course.completedactivities}/{course.totalactivities} actividades
                                                  </span>
                                                </div>
                                              )}
                                            </td>
                                            <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                              {course.timeallocated > 0 ? formatDate(course.timeallocated) : '—'}
                                            </td>
                                            <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                              {course.timestarted > 0 ? formatDate(course.timestarted) : 'Sin confirmar'}
                                            </td>
                                            <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                              {course.timeexpires > 0 ? formatDate(course.timeexpires) : 'Sin vencimiento'}
                                            </td>
                                          </tr>
                                        );
                                      })}
                                    </tbody>
                                  </table>
                                </div>
                              )}
                            </div>
                          </td>
                        </tr>
                      )}
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </div>

          <DataTablePagination
            page={page}
            perPage={perPage}
            currentDataLength={seats.length}
            displayTotalCount={total}
            totalPages={totalPages}
            loading={loading}
            onPageChange={onPageChange}
          />
        </div>
      )}

      <ConfirmDialog
        open={Boolean(revokeTarget)}
        onClose={handleCloseRevoke}
        onConfirm={handleConfirmRevoke}
        title="Revocar asiento de licencia"
        description={revokeDescription}
        confirmText="Revocar asiento"
        cancelText="Cancelar"
        variant="destructive"
        loading={revoking}
        error={revokeError}
      />
    </div>
  );
}
