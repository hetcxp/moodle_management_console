import React, { useState, useMemo } from 'react';
import { Link } from 'wouter';
import { Card } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { Input } from '../../components/ui/Input';
import { SelectorModal } from '../../components/ui/SelectorModal';
import { ConfirmDialog } from '../../components/ConfirmDialog';
import { LicensedActionButton } from '../../components/PermissionGate';
import { useToast } from '../../components/ui/Toast';
import { useSeatLicenseBind } from '../../hooks/queries/useSeatLicenseQueries';
import { formatDateOnly } from '../../lib/utils';
import { BookOpen, Plus, Trash2, Search, Info, Eye, EyeOff } from 'lucide-react';

const EMPTY_FILTERS = {};

/**
 * Linked courses tab allowing binding new courses (propagating pending seats) and unbinding courses.
 *
 * @param {Object} props
 */
export function SeatLicenseCoursesTab({
  licenseId = 0,
  courses = [],
  loading = false,
  mutating = false,
  selectorOpen: selectorOpenProp,
  onOpenSelector,
  onCloseSelector,
  onBindCourses,
  onUnbindCourse,
}) {
  const { addToast } = useToast();
  const bindMutation = useSeatLicenseBind();

  const [localSelectorOpen, setLocalSelectorOpen] = useState(false);
  const [courseSearch, setCourseSearch] = useState('');
  const [courseToUnbind, setCourseToUnbind] = useState(null);

  const isSelectorOpen = selectorOpenProp !== undefined ? selectorOpenProp : localSelectorOpen;
  const isBusy = mutating || bindMutation.isPending;

  const filteredCourses = useMemo(() => {
    const term = courseSearch.trim().toLowerCase();
    if (!term) return courses;
    return courses.filter((c) => (
      (c.fullname && c.fullname.toLowerCase().includes(term))
      || (c.shortname && c.shortname.toLowerCase().includes(term))
      || (c.categoryname && c.categoryname.toLowerCase().includes(term))
    ));
  }, [courses, courseSearch]);

  const handleOpenSelector = () => {
    if (onOpenSelector) {
      onOpenSelector();
      return;
    }
    setLocalSelectorOpen(true);
  };

  const handleCloseSelector = () => {
    if (onCloseSelector) {
      onCloseSelector();
      return;
    }
    setLocalSelectorOpen(false);
  };

  const handleSelectCourses = async (selectedIds) => {
    const cleanIds = Array.from(
      new Set((selectedIds || []).map((id) => Number(id)).filter((id) => id > 0))
    );
    if (cleanIds.length === 0) return;

    if (onBindCourses) {
      await onBindCourses(cleanIds);
      return;
    }

    if (!licenseId) return;
    try {
      const res = await bindMutation.mutateAsync({
        action: 'bind',
        target: 'courses',
        licenseid: Number(licenseId),
        targetids: cleanIds,
      });
      addToast({
        type: 'success',
        title: 'Cursos vinculados a la licencia',
        description: `Se propagaron ${res?.affectedallocations ?? 0} asignaciones pendientes de confirmación a ${res?.affectedusers ?? 0} usuarios.`,
      });
    } catch (err) {
      addToast({
        type: 'error',
        title: 'Error al vincular cursos',
        description: err?.message || 'No se pudieron vincular los cursos seleccionados.',
      });
    }
  };

  const handleConfirmUnbind = async () => {
    if (!courseToUnbind) return;
    const targetCourseId = Number(courseToUnbind.courseid);

    if (onUnbindCourse) {
      await onUnbindCourse(targetCourseId);
      setCourseToUnbind(null);
      return;
    }

    if (!licenseId) {
      setCourseToUnbind(null);
      return;
    }

    try {
      const res = await bindMutation.mutateAsync({
        action: 'unbind',
        target: 'courses',
        licenseid: Number(licenseId),
        targetids: [targetCourseId],
      });
      addToast({
        type: 'info',
        title: 'Curso desvinculado',
        description: res?.affectedallocations > 0
          ? `Se retiraron ${res.affectedallocations} asignaciones pendientes sin confirmar.`
          : 'El curso fue desvinculado conservando las matrículas ya confirmadas.',
      });
      setCourseToUnbind(null);
    } catch (err) {
      addToast({
        type: 'error',
        title: 'Error al desvincular curso',
        description: err?.message || 'No se pudo desvincular el curso.',
      });
    }
  };

  return (
    <div className="space-y-6">
      <div className="p-4 rounded-xl bg-blue-500/10 border border-blue-500/25 flex items-start gap-3 text-sm text-foreground">
        <Info className="h-5 w-5 text-blue-500 shrink-0 mt-0.5" aria-hidden="true" />
        <div className="space-y-1">
          <p className="font-semibold text-blue-600 dark:text-blue-400">
            Propagación automática a usuarios y cohortes vinculadas
          </p>
          <p className="text-xs text-muted-foreground leading-relaxed">
            Agregar un curso lo asigna automáticamente como pendiente de confirmación a todos los usuarios directos y miembros de cohortes vinculadas a esta licencia, sin matricularlos ni descontar cupos hasta que confirmen el uso dentro del curso.
          </p>
        </div>
      </div>

      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <h3 className="text-sm font-bold text-foreground">Cursos vinculados</h3>
          <Badge variant="secondary">{courses.length}</Badge>
        </div>

        <div className="flex items-center gap-2">
          {courses.length > 0 && (
            <div className="relative w-60">
              <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" aria-hidden="true" />
              <Input
                value={courseSearch}
                onChange={(e) => setCourseSearch(e.target.value)}
                placeholder="Filtrar cursos vinculados..."
                aria-label="Filtrar cursos vinculados"
                className="pl-8 h-9 text-xs"
              />
            </div>
          )}

          <LicensedActionButton
            variant="default"
            size="sm"
            onClick={handleOpenSelector}
            disabled={isBusy}
            title="Vincular cursos"
            className="flex items-center gap-1.5 text-xs"
          >
            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
            Vincular cursos
          </LicensedActionButton>
        </div>
      </div>

      {filteredCourses.length === 0 ? (
        <Card className="p-8 text-center border-dashed">
          <BookOpen className="h-8 w-8 text-muted-foreground mx-auto mb-2 opacity-50" aria-hidden="true" />
          <p className="text-sm font-medium text-foreground">
            {courseSearch
              ? 'No se encontraron cursos vinculados que coincidan con el filtro'
              : 'No hay cursos vinculados a esta licencia'}
          </p>
          <p className="text-xs text-muted-foreground mt-1 mb-4">
            Vincula uno o varios cursos del catálogo para habilitar su activación bajo esta licencia por cupos.
          </p>
          {!courseSearch && (
            <LicensedActionButton
              variant="outline"
              size="sm"
              onClick={handleOpenSelector}
              disabled={isBusy}
              title="Vincular cursos"
              className="inline-flex items-center gap-1.5 text-xs"
            >
              <Plus className="h-3.5 w-3.5" aria-hidden="true" />
              Vincular cursos
            </LicensedActionButton>
          )}
        </Card>
      ) : (
        <div className="border border-border rounded-xl overflow-hidden shadow-sm bg-card">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs text-foreground" aria-busy={loading}>
              <thead className="bg-muted/50 border-b border-border text-muted-foreground uppercase text-[10px] tracking-wider font-semibold">
                <tr>
                  <th scope="col" className="px-4 py-3">Curso</th>
                  <th scope="col" className="px-4 py-3">Categoría</th>
                  <th scope="col" className="px-4 py-3">Visibilidad</th>
                  <th scope="col" className="px-4 py-3">Vinculado el</th>
                  <th scope="col" className="px-4 py-3 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {filteredCourses.map((course) => (
                  <tr key={course.id || course.courseid} className="hover:bg-muted/30 transition-colors">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        <div className="h-8 w-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                          <BookOpen className="h-4 w-4" aria-hidden="true" />
                        </div>
                        <div className="min-w-0">
                          <Link
                            href={`/courses/${course.courseid}`}
                            className="font-semibold text-foreground hover:text-primary hover:underline transition-colors block truncate"
                          >
                            {course.fullname}
                          </Link>
                          <span className="text-[11px] text-muted-foreground font-mono">
                            {course.shortname}
                          </span>
                        </div>
                      </div>
                    </td>

                    <td className="px-4 py-3">
                      <span className="text-xs text-muted-foreground bg-muted/60 px-2 py-0.5 rounded">
                        {course.categoryname || 'Sin categoría'}
                      </span>
                    </td>

                    <td className="px-4 py-3">
                      <Badge
                        variant={Number(course.visible) === 1 ? 'success' : 'warning'}
                        className="text-[10px]"
                      >
                        {Number(course.visible) === 1 ? (
                          <span className="inline-flex items-center gap-1">
                            <Eye className="h-3 w-3" aria-hidden="true" /> Visible
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1">
                            <EyeOff className="h-3 w-3" aria-hidden="true" /> Oculto
                          </span>
                        )}
                      </Badge>
                    </td>

                    <td className="px-4 py-3 text-muted-foreground whitespace-nowrap">
                      {course.timecreated > 0 ? formatDateOnly(course.timecreated) : '—'}
                    </td>

                    <td className="px-4 py-3 text-right whitespace-nowrap">
                      <LicensedActionButton
                        variant="ghost"
                        size="sm"
                        disabled={isBusy}
                        title={`Desvincular ${course.fullname}`}
                        onClick={() => setCourseToUnbind(course)}
                        className="text-destructive hover:text-destructive hover:bg-destructive/10 text-xs"
                      >
                        <Trash2 className="h-3.5 w-3.5 mr-1.5" aria-hidden="true" />
                        Desvincular
                      </LicensedActionButton>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <SelectorModal
        open={isSelectorOpen}
        onClose={handleCloseSelector}
        title="Vincular cursos a la licencia"
        entityType="courses"
        multiple={true}
        extraFilters={EMPTY_FILTERS}
        onSelect={handleSelectCourses}
      />

      <ConfirmDialog
        open={Boolean(courseToUnbind)}
        onClose={() => setCourseToUnbind(null)}
        onConfirm={handleConfirmUnbind}
        title="Desvincular curso de la licencia"
        description={`¿Estás seguro de desvincular "${courseToUnbind?.fullname}" de esta licencia? Se retirarán únicamente las asignaciones pendientes que aún no fueron confirmadas por los estudiantes; las matrículas activas se conservan.`}
        confirmText="Desvincular"
        cancelText="Cancelar"
        variant="destructive"
        loading={isBusy}
      />
    </div>
  );
}
