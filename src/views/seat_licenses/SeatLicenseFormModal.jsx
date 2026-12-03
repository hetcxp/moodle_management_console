import React, { useState, useEffect, useMemo } from 'react';
import { Search, X, BookOpen, Check, Lock, Loader2 } from 'lucide-react';
import { Dialog } from '../../components/ui/Dialog';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import { Badge } from '../../components/ui/Badge';
import { useCourses } from '../../hooks/queries/useCourseQueries';
import { createDebounce } from '../../utils/timerPolicy';

function timestampToDateInput(ts) {
  const num = Number(ts);
  if (!Number.isFinite(num) || num <= 0) return '';
  const date = new Date(num * 1000);
  if (Number.isNaN(date.getTime())) return '';
  return date.toISOString().slice(0, 10);
}

function dateInputToTimestamp(value) {
  if (!value || typeof value !== 'string') return 0;
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim());
  if (!match) return 0;
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  const utcMs = Date.UTC(year, month - 1, day, 0, 0, 0, 0);
  if (!Number.isFinite(utcMs)) return 0;
  return Math.floor(utcMs / 1000);
}

function InitialCoursesSelector({ selectedCourses, onToggleCourse, onRemoveCourse }) {
  const [searchInput, setSearchInput] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');

  const debouncer = useMemo(
    () =>
      createDebounce((val) => {
        setDebouncedSearch(val);
      }, 300),
    []
  );

  useEffect(() => {
    return () => {
      debouncer.cancel();
    };
  }, [debouncer]);

  const handleSearchChange = (e) => {
    const val = e.target.value;
    setSearchInput(val);
    debouncer.run(val);
  };

  const { data: coursesData, isLoading: loadingCourses } = useCourses({
    page: 0,
    perpage: 12,
    sort: 'fullname',
    dir: 'ASC',
    search: debouncedSearch.trim(),
  });

  const courses = Array.isArray(coursesData?.courses) ? coursesData.courses : [];
  const selectedIdsSet = useMemo(
    () => new Set(selectedCourses.map((c) => Number(c.id))),
    [selectedCourses]
  );

  return (
    <div className="space-y-2.5 pt-1">
      <div className="flex items-center justify-between gap-2">
        <label htmlFor="seatlicense-course-search" className="text-xs font-semibold text-foreground">
          Cursos iniciales vinculados (opcional)
        </label>
        <Badge variant="secondary">
          {selectedCourses.length} {selectedCourses.length === 1 ? 'curso' : 'cursos'}
        </Badge>
      </div>

      {selectedCourses.length > 0 && (
        <div className="flex flex-wrap gap-1.5 p-2 rounded-lg bg-muted/40 border border-border/60">
          {selectedCourses.map((course) => (
            <span
              key={course.id}
              className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 text-primary border border-primary/20 px-2.5 py-0.5 text-xs font-medium"
            >
              <span className="max-w-[200px] truncate">{course.fullname}</span>
              <button
                type="button"
                onClick={() => onRemoveCourse(course.id)}
                aria-label={`Quitar curso ${course.fullname}`}
                className="rounded-full p-0.5 hover:bg-primary/20 transition-colors"
              >
                <X className="h-3 w-3" aria-hidden="true" />
              </button>
            </span>
          ))}
        </div>
      )}

      <div className="relative">
        <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" aria-hidden="true" />
        <Input
          id="seatlicense-course-search"
          type="search"
          value={searchInput}
          onChange={handleSearchChange}
          placeholder="Buscar cursos por nombre o código..."
          className="pl-9 pr-8"
        />
        {searchInput && (
          <button
            type="button"
            onClick={() => {
              debouncer.cancel();
              setSearchInput('');
              setDebouncedSearch('');
            }}
            aria-label="Limpiar búsqueda de cursos"
            className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground p-0.5"
          >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        )}
      </div>

      <div className="border border-border/70 rounded-lg bg-background/60 max-h-44 overflow-y-auto divide-y divide-border/40">
        {loadingCourses ? (
          <div className="flex items-center justify-center gap-2 py-6 text-xs text-muted-foreground">
            <Loader2 className="h-4 w-4 animate-spin text-primary" aria-hidden="true" />
            <span>Buscando cursos del catálogo...</span>
          </div>
        ) : courses.length === 0 ? (
          <div className="py-5 text-center text-xs text-muted-foreground">
            No se encontraron cursos con ese criterio.
          </div>
        ) : (
          courses.map((course) => {
            const isSelected = selectedIdsSet.has(Number(course.id));
            return (
              <button
                key={course.id}
                type="button"
                aria-pressed={isSelected}
                onClick={() => onToggleCourse(course)}
                className={`w-full text-left px-3 py-2 flex items-center justify-between gap-3 transition-colors hover:bg-muted/50 ${
                  isSelected ? 'bg-primary/5' : ''
                }`}
              >
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-1.5 text-xs font-semibold text-foreground truncate">
                    <BookOpen className="h-3.5 w-3.5 text-primary shrink-0" aria-hidden="true" />
                    <span className="truncate">{course.fullname}</span>
                  </div>
                  <div className="text-[11px] text-muted-foreground font-mono truncate pl-5">
                    {course.shortname}
                  </div>
                </div>
                <span
                  className={`inline-flex h-5 w-5 shrink-0 items-center justify-center rounded border ${
                    isSelected
                      ? 'bg-primary border-primary text-primary-foreground'
                      : 'border-muted-foreground/40 bg-background'
                  }`}
                >
                  {isSelected && <Check className="h-3 w-3 stroke-[3]" aria-hidden="true" />}
                </span>
              </button>
            );
          })
        )}
      </div>
      <p className="text-[11px] text-muted-foreground">
        También podrás vincular o desvincular cursos en cualquier momento desde el detalle de la licencia.
      </p>
    </div>
  );
}

export function SeatLicenseFormModal({
  open,
  license = null,
  onClose,
  onSubmit,
  submitting = false,
}) {
  const isEditing = Boolean(license?.id);
  const consumedSeats = Number(license?.consumedseats ?? 0);
  const isTypeLocked = isEditing && consumedSeats > 0;
  const minAllocations = isEditing ? Math.max(1, consumedSeats) : 1;

  const [name, setName] = useState('');
  const [reference, setReference] = useState('');
  const [licensetype, setLicensetype] = useState('0');
  const [allocations, setAllocations] = useState('10');
  const [validfrom, setValidfrom] = useState('');
  const [expiresafter, setExpiresafter] = useState('');
  const [validlengthdays, setValidlengthdays] = useState('0');
  const [cutoffdate, setCutoffdate] = useState('');
  const [status, setStatus] = useState('1');
  const [selectedCourses, setSelectedCourses] = useState([]);
  const [error, setError] = useState('');

  const initialDates = useMemo(() => {
    if (!license) {
      return { validfrom: '', expiresafter: '', cutoffdate: '' };
    }
    return {
      validfrom: timestampToDateInput(license.validfrom),
      expiresafter: timestampToDateInput(license.expiresafter),
      cutoffdate: timestampToDateInput(license.cutoffdate),
    };
  }, [license]);

  useEffect(() => {
    if (!open) return;
    if (license) {
      setName(license.name || '');
      setReference(license.reference || '');
      setLicensetype(String(license.licensetype ?? 0));
      setAllocations(String(license.allocations ?? 1));
      setValidfrom(timestampToDateInput(license.validfrom));
      setExpiresafter(timestampToDateInput(license.expiresafter));
      setValidlengthdays(String(license.validlengthdays ?? 0));
      setCutoffdate(timestampToDateInput(license.cutoffdate));
      setStatus(String(license.status ?? 1));
      setSelectedCourses([]);
    } else {
      setName('');
      setReference('');
      setLicensetype('0');
      setAllocations('10');
      setValidfrom('');
      setExpiresafter('');
      setValidlengthdays('0');
      setCutoffdate('');
      setStatus('1');
      setSelectedCourses([]);
    }
    setError('');
  }, [open, license]);

  const handleToggleCourse = (course) => {
    setSelectedCourses((prev) => {
      const exists = prev.some((c) => Number(c.id) === Number(course.id));
      if (exists) {
        return prev.filter((c) => Number(c.id) !== Number(course.id));
      }
      return [...prev, { id: Number(course.id), fullname: course.fullname, shortname: course.shortname }];
    });
  };

  const handleRemoveCourse = (courseId) => {
    setSelectedCourses((prev) => prev.filter((c) => Number(c.id) !== Number(courseId)));
  };

  const handleClose = () => {
    if (submitting) return;
    setError('');
    if (onClose) onClose();
  };

  const handleSubmit = async (e) => {
    if (e) e.preventDefault();
    const trimmedName = name.trim();
    if (!trimmedName) {
      setError('El nombre de la licencia es obligatorio.');
      return;
    }

    const parsedAllocations = Number.parseInt(allocations, 10);
    if (!Number.isFinite(parsedAllocations) || parsedAllocations < minAllocations) {
      setError(
        isEditing && consumedSeats > 0
          ? `El total de cupos debe ser al menos ${minAllocations} (cupos ya consumidos).`
          : 'El total de cupos debe ser al menos 1.'
      );
      return;
    }

    const parsedValidLength = validlengthdays === '' ? 0 : Number.parseInt(validlengthdays, 10);
    if (!Number.isFinite(parsedValidLength) || parsedValidLength < 0) {
      setError('La duración en días desde confirmación no puede ser negativa.');
      return;
    }

    const resolvedValidFrom = isEditing && validfrom === initialDates.validfrom
      ? Number(license?.validfrom ?? 0)
      : dateInputToTimestamp(validfrom);
    const resolvedExpiresAfter = isEditing && expiresafter === initialDates.expiresafter
      ? Number(license?.expiresafter ?? 0)
      : dateInputToTimestamp(expiresafter);
    const resolvedCutoffDate = isEditing && cutoffdate === initialDates.cutoffdate
      ? Number(license?.cutoffdate ?? 0)
      : dateInputToTimestamp(cutoffdate);

    if (resolvedExpiresAfter > 0 && resolvedExpiresAfter < resolvedValidFrom) {
      setError('La fecha límite de activación no puede ser anterior a la fecha de inicio.');
      return;
    }
    if (resolvedCutoffDate > 0 && resolvedCutoffDate < resolvedValidFrom) {
      setError('La fecha de corte no puede ser anterior a la fecha de inicio.');
      return;
    }

    const trimmedRef = reference.trim();
    const payload = isEditing
      ? {
          action: 'update',
          licenseid: Number(license.id),
          name: trimmedName,
          reference: trimmedRef,
          licensetype: isTypeLocked ? -1 : Number.parseInt(licensetype, 10),
          allocations: parsedAllocations,
          validfrom: resolvedValidFrom,
          expiresafter: resolvedExpiresAfter,
          validlengthdays: parsedValidLength,
          cutoffdate: resolvedCutoffDate,
          status: Number.parseInt(status, 10),
        }
      : {
          action: 'create',
          name: trimmedName,
          reference: trimmedRef || null,
          licensetype: Number.parseInt(licensetype, 10),
          allocations: parsedAllocations,
          validfrom: resolvedValidFrom,
          expiresafter: resolvedExpiresAfter,
          validlengthdays: parsedValidLength,
          cutoffdate: resolvedCutoffDate,
          status: Number.parseInt(status, 10),
          courseids: selectedCourses.map((c) => Number(c.id)),
        };

    try {
      setError('');
      if (onSubmit) {
        await onSubmit(payload);
      }
    } catch (err) {
      setError(err?.message || 'No se pudo guardar la licencia por cupos.');
    }
  };

  return (
    <Dialog
      open={open}
      onClose={handleClose}
      title={isEditing ? `Editar licencia: ${license.name}` : 'Nueva Licencia por Cupos'}
      description="Configura la capacidad, modalidad de reutilización y ventana de vigencia de los cupos."
      maxWidth="max-w-2xl"
      footer={
        <>
          <Button type="button" variant="outline" onClick={handleClose} disabled={submitting}>
            Cancelar
          </Button>
          <Button type="button" onClick={handleSubmit} disabled={submitting}>
            {submitting
              ? (isEditing ? 'Guardando...' : 'Creando...')
              : (isEditing ? 'Guardar cambios' : 'Crear licencia')}
          </Button>
        </>
      }
    >
      <form id="seat-license-form" onSubmit={handleSubmit} className="space-y-4 py-1">
        {error && (
          <div
            role="alert"
            aria-live="assertive"
            className="p-3 text-xs font-medium text-destructive bg-destructive/10 border border-destructive/25 rounded-lg"
          >
            {error}
          </div>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="space-y-1.5">
            <label htmlFor="seatlicense-name" className="text-xs font-semibold text-foreground">
              Nombre de la licencia <span className="text-destructive">*</span>
            </label>
            <Input
              id="seatlicense-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Ej: Cohorte Corporativa Q1 2026"
              maxLength={255}
              required
              autoFocus
            />
          </div>

          <div className="space-y-1.5">
            <label htmlFor="seatlicense-reference" className="text-xs font-semibold text-foreground">
              Referencia externa (opcional)
            </label>
            <Input
              id="seatlicense-reference"
              value={reference}
              onChange={(e) => setReference(e.target.value)}
              placeholder="Ej: OC-2026-045"
              maxLength={255}
            />
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div className="space-y-1.5">
            <label htmlFor="seatlicense-type" className="text-xs font-semibold text-foreground">
              Tipo de licencia
            </label>
            <Select
              id="seatlicense-type"
              value={licensetype}
              onChange={(e) => setLicensetype(e.target.value)}
              disabled={isTypeLocked}
              disabledReason={
                isTypeLocked
                  ? 'No se puede cambiar el tipo cuando la licencia ya tiene cupos consumidos.'
                  : undefined
              }
            >
              <option value="0">Standard (cupo definitivo)</option>
              <option value="1">Reusable (cupo liberable)</option>
            </Select>
            {isTypeLocked && (
              <p className="text-[11px] text-amber-600 dark:text-amber-400 flex items-center gap-1">
                <Lock className="h-3 w-3 shrink-0" aria-hidden="true" />
                <span>Tipo bloqueado por {consumedSeats} cupo(s) ya consumidos.</span>
              </p>
            )}
          </div>

          <div className="space-y-1.5">
            <label htmlFor="seatlicense-allocations" className="text-xs font-semibold text-foreground">
              Total de cupos <span className="text-destructive">*</span>
            </label>
            <Input
              id="seatlicense-allocations"
              type="number"
              min={minAllocations}
              step={1}
              value={allocations}
              onChange={(e) => setAllocations(e.target.value)}
              required
            />
            {isEditing && consumedSeats > 0 && (
              <p className="text-[11px] text-muted-foreground">
                Mínimo {minAllocations} según cupos consumidos.
              </p>
            )}
          </div>

          <div className="space-y-1.5">
            <label htmlFor="seatlicense-status" className="text-xs font-semibold text-foreground">
              Estado
            </label>
            <Select
              id="seatlicense-status"
              value={status}
              onChange={(e) => setStatus(e.target.value)}
            >
              <option value="1">Activa</option>
              <option value="0">Inactiva</option>
            </Select>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="space-y-1.5">
            <label htmlFor="seatlicense-validfrom" className="text-xs font-semibold text-foreground">
              Válida desde (opcional)
            </label>
            <Input
              id="seatlicense-validfrom"
              type="date"
              value={validfrom}
              onChange={(e) => setValidfrom(e.target.value)}
            />
          </div>

          <div className="space-y-1.5">
            <label htmlFor="seatlicense-expiresafter" className="text-xs font-semibold text-foreground">
              Fecha límite de activación (opcional)
            </label>
            <Input
              id="seatlicense-expiresafter"
              type="date"
              value={expiresafter}
              onChange={(e) => setExpiresafter(e.target.value)}
            />
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="space-y-1.5">
            <label htmlFor="seatlicense-validlengthdays" className="text-xs font-semibold text-foreground">
              Duración en días desde confirmación
            </label>
            <Input
              id="seatlicense-validlengthdays"
              type="number"
              min={0}
              step={1}
              value={validlengthdays}
              onChange={(e) => setValidlengthdays(e.target.value)}
              placeholder="0 = sin límite de días"
            />
            <p className="text-[11px] text-muted-foreground">
              Inicia cuando el usuario confirma su primer curso (0 = ilimitado).
            </p>
          </div>

          <div className="space-y-1.5">
            <label htmlFor="seatlicense-cutoffdate" className="text-xs font-semibold text-foreground">
              Fecha de corte absoluta (opcional)
            </label>
            <Input
              id="seatlicense-cutoffdate"
              type="date"
              value={cutoffdate}
              onChange={(e) => setCutoffdate(e.target.value)}
            />
            <p className="text-[11px] text-muted-foreground">
              Fecha máxima en la que expiran todos los asientos activos.
            </p>
          </div>
        </div>

        {open && !isEditing && (
          <InitialCoursesSelector
            selectedCourses={selectedCourses}
            onToggleCourse={handleToggleCourse}
            onRemoveCourse={handleRemoveCourse}
          />
        )}
      </form>
    </Dialog>
  );
}
