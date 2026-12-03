import React, { useCallback } from 'react';
import { useLocation } from 'wouter';
import { useSeatLicenseDetailState } from './seat_licenses/useSeatLicenseDetailState';
import { SeatLicenseUsageTab } from './seat_licenses/SeatLicenseUsageTab';
import { SeatLicenseCoursesTab } from './seat_licenses/SeatLicenseCoursesTab';
import { SeatLicenseBindingsTab } from './seat_licenses/SeatLicenseBindingsTab';
import { SeatLicenseDependencyGuardCard } from './seat_licenses/SeatLicenseDependencyGuardCard';
import { Button } from '../components/ui/Button';
import { Badge } from '../components/ui/Badge';
import { formatDateOnly } from '../lib/utils';
import {
  ChevronLeft,
  ChevronRight,
  KeyRound,
  Calendar,
  Clock,
  Users,
  CheckCircle2,
  AlertCircle,
  BookOpen,
  Layers,
  RotateCw,
  Loader2,
  ShieldCheck,
} from 'lucide-react';

/**
 * Detail view for an individual seat license: seat KPIs, operational usage by holder, linked courses, and bindings.
 *
 * @param {Object} props
 */
export function SeatLicenseDetailView({
  id,
  licenseId: propLicenseId,
  onBack,
  parentLabel = 'Licencias por Cupos',
}) {
  const [, setLocation] = useLocation();
  const fallbackBack = useCallback(() => setLocation('/seat-licenses'), [setLocation]);
  const handleBack = onBack || fallbackBack;

  const {
    licenseId,
    license,
    courses = [],
    users = [],
    cohorts = [],
    seats = [],
    totalSeats = 0,
    dependencies = { missing: [], loading: false },
    loading = false,
    error = null,
    activeTab = 'usage',
    setActiveTab,
    usageFilters = {},
    setPage,
    setSeatState,
    setCourseId,
    setCohortId,
    setAllocSource,
    setSearch,
    resetUsageFilters,
    expandedUserIds = [],
    toggleExpandedUser,
    bindingModalTarget = null,
    openBindingModal,
    closeBindingModal,
    bindingLoading = false,
    handleBindTarget,
    handleUnbindTarget,
    revokeTarget = null,
    revokeError = '',
    revoking = false,
    requestRevokeSeat,
    cancelRevokeSeat,
    confirmRevokeSeat,
    refetch,
  } = useSeatLicenseDetailState(propLicenseId ?? id);

  if (dependencies?.loading && !license) {
    return (
      <div className="p-12 text-center text-sm text-muted-foreground animate-fadeIn flex flex-col items-center gap-3">
        <Loader2 className="h-6 w-6 animate-spin text-primary" aria-hidden="true" />
        <span>Verificando módulo de licencias por cupos...</span>
      </div>
    );
  }

  if (dependencies?.missing?.length > 0) {
    return (
      <div className="space-y-6 animate-fadeIn">
        <nav aria-label="Breadcrumb" className="flex items-center text-sm font-medium text-muted-foreground">
          <button
            type="button"
            onClick={handleBack}
            className="flex items-center hover:text-foreground transition-colors"
          >
            <ChevronLeft className="h-4 w-4 mr-1" aria-hidden="true" />
            {parentLabel}
          </button>
        </nav>
        <SeatLicenseDependencyGuardCard
          missing={dependencies.missing}
          installed={dependencies.installed}
        />
      </div>
    );
  }

  if (!licenseId) {
    return (
      <div className="p-8 text-center space-y-4 animate-fadeIn">
        <div className="text-destructive font-semibold">
          Identificador de licencia inválido.
        </div>
        <Button variant="outline" onClick={handleBack}>
          Volver al listado
        </Button>
      </div>
    );
  }

  if (loading && !license) {
    return (
      <div className="p-12 text-center text-sm text-muted-foreground animate-fadeIn flex flex-col items-center gap-3">
        <Loader2 className="h-6 w-6 animate-spin text-primary" aria-hidden="true" />
        <span>Cargando detalles de la licencia por cupos...</span>
      </div>
    );
  }

  if (error || !license) {
    return (
      <div className="p-8 text-center space-y-4 animate-fadeIn">
        <div className="text-destructive font-semibold">
          {error?.message || 'No se pudo cargar la licencia por cupos solicitada.'}
        </div>
        <Button variant="outline" onClick={handleBack}>
          Volver al listado
        </Button>
      </div>
    );
  }

  const isReusable = Number(license.licensetype) === 1;
  const isActive = Number(license.status) === 1;
  const totalAllocations = Number(license.allocations ?? 0);
  const inUseSeats = Number(license.inuseseats ?? 0);
  const pendingUsers = Number(license.pendingusers ?? 0);
  const availableSeats = Number(license.availableseats ?? 0);
  const expiredSeats = Number(license.expiredseats ?? 0);
  const linkedCoursesCount = Number(license.linkedcoursescount ?? courses.length);
  const linkedUsersCount = Number(license.linkeduserscount ?? users.length);
  const linkedCohortsCount = Number(license.linkedcohortscount ?? cohorts.length);
  const usagePct = totalAllocations > 0
    ? Math.min(100, Math.round((inUseSeats / totalAllocations) * 100))
    : 0;

  return (
    <div className="space-y-6 animate-fadeIn">
      {/* Cabecera y Breadcrumb */}
      <div className="flex flex-col gap-4 border-b border-border/70 pb-6">
        <nav aria-label="Breadcrumb" className="flex items-center text-sm font-medium text-muted-foreground">
          <button
            type="button"
            onClick={handleBack}
            className="flex items-center hover:text-foreground transition-colors"
          >
            <ChevronLeft className="h-4 w-4 mr-1" aria-hidden="true" />
            {parentLabel}
          </button>
          <ChevronRight className="h-4 w-4 mx-2 opacity-50" aria-hidden="true" />
          <span className="text-foreground truncate max-w-[320px]">{license.name}</span>
        </nav>

        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-start sm:items-center gap-3">
            <div className="p-3 bg-primary/10 text-primary rounded-xl shrink-0">
              <KeyRound className="h-6 w-6" aria-hidden="true" />
            </div>
            <div className="space-y-1">
              <div className="flex items-center gap-2.5 flex-wrap">
                <h1 className="text-2xl font-bold tracking-tight text-foreground">
                  {license.name}
                </h1>
                <Badge
                  variant={isReusable ? 'info' : 'default'}
                  title={
                    isReusable
                      ? 'Licencia reutilizable: los cupos se liberan al expirar o revocar'
                      : 'Licencia estándar: 1 cupo definitivo por titular'
                  }
                >
                  {isReusable ? 'Reusable' : 'Standard'}
                </Badge>
                <Badge variant={isActive ? 'success' : 'warning'}>
                  {isActive ? 'Activa' : 'Inactiva'}
                </Badge>
                {license.reference && (
                  <span className="text-xs text-muted-foreground font-mono bg-muted/60 px-2 py-0.5 rounded">
                    {license.reference}
                  </span>
                )}
              </div>

              <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground pt-0.5">
                <span className="flex items-center gap-1.5">
                  <Calendar className="h-3.5 w-3.5" aria-hidden="true" />
                  {license.validfrom > 0
                    ? `Vigente desde: ${formatDateOnly(license.validfrom)}`
                    : 'Vigencia inmediata'}
                </span>
                {license.expiresafter > 0 && (
                  <>
                    <span>•</span>
                    <span className="flex items-center gap-1.5">
                      <Clock className="h-3.5 w-3.5" aria-hidden="true" />
                      Activar antes de: {formatDateOnly(license.expiresafter)}
                    </span>
                  </>
                )}
                {license.validlengthdays > 0 && (
                  <>
                    <span>•</span>
                    <span>Duración asiento: {license.validlengthdays} días</span>
                  </>
                )}
                {license.cutoffdate > 0 && (
                  <>
                    <span>•</span>
                    <span>Cierre límite: {formatDateOnly(license.cutoffdate)}</span>
                  </>
                )}
                <span>•</span>
                <span className="flex items-center gap-1">
                  <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                  1 cupo por usuario (multicurso)
                </span>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <Button
              variant="outline"
              size="sm"
              onClick={() => refetch?.()}
              disabled={loading}
              className="text-xs gap-1.5"
            >
              <RotateCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} aria-hidden="true" />
              Refrescar
            </Button>
          </div>
        </div>
      </div>

      {/* KPIs del Asiento */}
      <section
        aria-label="Indicadores de cupos de la licencia"
        className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4"
      >
        <div className="bg-card/60 backdrop-blur-md rounded-2xl border border-border p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="p-2.5 bg-primary/10 text-primary rounded-xl shrink-0">
              <Users className="h-5 w-5" aria-hidden="true" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                En uso / Totales
              </p>
              <h2 className="text-xl font-bold tracking-tight text-foreground mt-0.5">
                {inUseSeats} / {totalAllocations}
              </h2>
            </div>
          </div>
          <div className="space-y-1.5 pt-2 border-t border-border/40">
            <div
              role="progressbar"
              aria-valuenow={usagePct}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-label={`Ocupación de cupos: ${usagePct}%`}
              className="w-full bg-muted/70 rounded-full h-1.5 overflow-hidden"
            >
              <div
                className="bg-primary h-full rounded-full transition-all duration-500"
                style={{ width: `${usagePct}%` }}
              />
            </div>
            <p className="text-[11px] text-muted-foreground">
              {usagePct}% ocupación activa ({license.consumedseats ?? inUseSeats} consumidos)
            </p>
          </div>
        </div>

        <div className="bg-card/60 backdrop-blur-md rounded-2xl border border-border p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="p-2.5 bg-amber-500/10 text-amber-600 dark:text-amber-400 rounded-xl shrink-0">
              <Clock className="h-5 w-5" aria-hidden="true" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                Pendientes de confirmar
              </p>
              <h2 className="text-xl font-bold tracking-tight text-foreground mt-0.5">
                {pendingUsers}
              </h2>
            </div>
          </div>
          <div className="pt-2 border-t border-border/40 text-xs text-muted-foreground">
            0 cupos descontados aún
          </div>
        </div>

        <div className="bg-card/60 backdrop-blur-md rounded-2xl border border-border p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="p-2.5 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 rounded-xl shrink-0">
              <CheckCircle2 className="h-5 w-5" aria-hidden="true" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                Disponibles
              </p>
              <h2 className="text-xl font-bold tracking-tight text-foreground mt-0.5">
                {availableSeats}
              </h2>
            </div>
          </div>
          <div className="pt-2 border-t border-border/40 text-xs text-muted-foreground">
            Cupos libres para nuevos titulares
          </div>
        </div>

        <div className="bg-card/60 backdrop-blur-md rounded-2xl border border-border p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="p-2.5 bg-rose-500/10 text-rose-600 dark:text-rose-400 rounded-xl shrink-0">
              <AlertCircle className="h-5 w-5" aria-hidden="true" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                Expirados
              </p>
              <h2 className="text-xl font-bold tracking-tight text-foreground mt-0.5">
                {expiredSeats}
              </h2>
            </div>
          </div>
          <div className="pt-2 border-t border-border/40 text-xs text-muted-foreground">
            {isReusable ? 'Cupos devueltos al pool' : 'Cupos definitivos vencidos'}
          </div>
        </div>

        <div className="bg-card/60 backdrop-blur-md rounded-2xl border border-border p-4 sm:p-5 shadow-sm flex flex-col justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="p-2.5 bg-blue-500/10 text-blue-600 dark:text-blue-400 rounded-xl shrink-0">
              <BookOpen className="h-5 w-5" aria-hidden="true" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                Cursos vinculados
              </p>
              <h2 className="text-xl font-bold tracking-tight text-foreground mt-0.5">
                {linkedCoursesCount}
              </h2>
            </div>
          </div>
          <div className="pt-2 border-t border-border/40 text-xs text-muted-foreground">
            {linkedUsersCount} usuarios • {linkedCohortsCount} cohortes
          </div>
        </div>
      </section>

      {/* Barra de 3 Pestañas Tipo Píldora */}
      <div
        role="tablist"
        aria-label="Secciones de gestión de la licencia"
        className="inline-flex flex-wrap p-1 bg-muted/60 rounded-xl border border-border/50"
      >
        <button
          type="button"
          role="tab"
          id="tab-usage"
          aria-selected={activeTab === 'usage'}
          aria-controls="panel-usage"
          onClick={() => setActiveTab('usage')}
          className={`flex items-center gap-2 px-4 py-2 rounded-lg text-sm transition-all ${
            activeTab === 'usage'
              ? 'bg-card text-foreground shadow-sm font-semibold'
              : 'text-muted-foreground hover:text-foreground'
          }`}
        >
          <Users className="h-4 w-4" aria-hidden="true" />
          <span>Uso operativo</span>
          <Badge variant="secondary" className="text-xs px-1.5 py-0.5">
            {totalSeats}
          </Badge>
        </button>

        <button
          type="button"
          role="tab"
          id="tab-courses"
          aria-selected={activeTab === 'courses'}
          aria-controls="panel-courses"
          onClick={() => setActiveTab('courses')}
          className={`flex items-center gap-2 px-4 py-2 rounded-lg text-sm transition-all ${
            activeTab === 'courses'
              ? 'bg-card text-foreground shadow-sm font-semibold'
              : 'text-muted-foreground hover:text-foreground'
          }`}
        >
          <BookOpen className="h-4 w-4" aria-hidden="true" />
          <span>Cursos vinculados</span>
          <Badge variant="secondary" className="text-xs px-1.5 py-0.5">
            {linkedCoursesCount}
          </Badge>
        </button>

        <button
          type="button"
          role="tab"
          id="tab-bindings"
          aria-selected={activeTab === 'bindings'}
          aria-controls="panel-bindings"
          onClick={() => setActiveTab('bindings')}
          className={`flex items-center gap-2 px-4 py-2 rounded-lg text-sm transition-all ${
            activeTab === 'bindings'
              ? 'bg-card text-foreground shadow-sm font-semibold'
              : 'text-muted-foreground hover:text-foreground'
          }`}
        >
          <Layers className="h-4 w-4" aria-hidden="true" />
          <span>Usuarios y cohortes</span>
          <Badge variant="secondary" className="text-xs px-1.5 py-0.5">
            {linkedUsersCount + linkedCohortsCount}
          </Badge>
        </button>
      </div>

      {/* Contenido de Pestañas */}
      <div
        role="tabpanel"
        id={`panel-${activeTab}`}
        aria-labelledby={`tab-${activeTab}`}
        className="pt-1"
      >
        {activeTab === 'usage' && (
          <SeatLicenseUsageTab
            license={license}
            seats={seats}
            total={totalSeats}
            courses={courses}
            cohorts={cohorts}
            loading={loading}
            revoking={revoking}
            filters={usageFilters}
            onPageChange={setPage}
            onSeatStateChange={setSeatState}
            onAllocSourceChange={setAllocSource}
            onCourseIdChange={setCourseId}
            onCohortIdChange={setCohortId}
            onSearchChange={setSearch}
            onResetFilters={resetUsageFilters}
            onRefresh={refetch}
            expandedUserIds={expandedUserIds}
            onToggleExpand={toggleExpandedUser}
            revokeTarget={revokeTarget}
            revokeError={revokeError}
            onRequestRevokeSeat={requestRevokeSeat}
            onCancelRevokeSeat={cancelRevokeSeat}
            onConfirmRevokeSeat={confirmRevokeSeat}
          />
        )}

        {activeTab === 'courses' && (
          <SeatLicenseCoursesTab
            licenseId={licenseId}
            courses={courses}
            loading={loading}
            mutating={bindingLoading}
            selectorOpen={bindingModalTarget === 'courses'}
            onOpenSelector={() => openBindingModal('courses')}
            onCloseSelector={closeBindingModal}
            onBindCourses={(courseIds) => handleBindTarget('courses', courseIds)}
            onUnbindCourse={(courseId) => handleUnbindTarget('courses', [courseId])}
          />
        )}

        {activeTab === 'bindings' && (
          <SeatLicenseBindingsTab
            licenseId={licenseId}
            users={users}
            cohorts={cohorts}
            loading={loading}
            mutating={bindingLoading}
            selectorTarget={
              bindingModalTarget === 'users' || bindingModalTarget === 'cohorts'
                ? bindingModalTarget
                : null
            }
            onOpenSelector={openBindingModal}
            onCloseSelector={closeBindingModal}
            onBindUsers={(userIds) => handleBindTarget('users', userIds)}
            onUnbindUser={(userId) => handleUnbindTarget('users', [userId])}
            onBindCohorts={(cohortIds) => handleBindTarget('cohorts', cohortIds)}
            onUnbindCohort={(cohortId) => handleUnbindTarget('cohorts', [cohortId])}
          />
        )}
      </div>
    </div>
  );
}
