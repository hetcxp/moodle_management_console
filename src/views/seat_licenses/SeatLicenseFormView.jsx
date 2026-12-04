import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  ArrowLeft,
  ChevronRight,
  KeyRound,
  Calendar,
  Clock,
  Search,
  X,
  BookOpen,
  Check,
  Lock,
  Loader2,
  Save,
  ShieldCheck,
  AlertCircle,
  Info,
} from 'lucide-react';
import { Button } from '../../components/ui/Button';
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '../../components/ui/Card';
import { Input } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import { Badge } from '../../components/ui/Badge';
import { useCourses } from '../../hooks/queries/useCourseQueries';
import { createDebounce } from '../../utils/timerPolicy';
import { t } from '../../config/i18n';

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
    <div className="space-y-3">
      <div className="flex items-center justify-between gap-2">
        <label htmlFor="seatlicense-course-search" className="text-xs font-semibold text-foreground">
          Cursos iniciales vinculados (opcional)
        </label>
        <Badge variant="secondary">
          {selectedCourses.length} {selectedCourses.length === 1 ? 'curso' : 'cursos'}
        </Badge>
      </div>

      {selectedCourses.length > 0 && (
        <div className="flex flex-wrap gap-1.5 p-2.5 rounded-lg bg-muted/40 border border-border/60">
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

      <div className="border border-border/70 rounded-lg bg-background/60 max-h-64 overflow-y-auto divide-y divide-border/40">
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
                className={`w-full text-left px-3 py-2.5 flex items-center justify-between gap-3 transition-colors hover:bg-muted/50 ${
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

/**
 * Full-page 2-column subview for creating or editing a seat license.
 *
 * @param {Object} props
 */
export function SeatLicenseFormView({
  license = null,
  onClose,
  onCancel,
  onBack,
  onSubmit,
  onSaved,
  submitting = false,
  saving: savingProp,
  parentLabel,
}) {
  const isEditing = Boolean(license?.id);
  const isSaving = Boolean(submitting || savingProp);
  const consumedSeats = Number(license?.consumedseats ?? 0);
  const isTypeLocked = isEditing && consumedSeats > 0;
  const minAllocations = isEditing ? Math.max(1, consumedSeats) : 1;
  const resolvedParentLabel = parentLabel || t('seatLicenses.title', 'Licencias por Cupos');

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
  const [fieldErrors, setFieldErrors] = useState({});

  const nameInputRef = useRef(null);
  const allocationsInputRef = useRef(null);
  const validLengthInputRef = useRef(null);
  const expiresAfterInputRef = useRef(null);
  const cutoffDateInputRef = useRef(null);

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
    setFieldErrors({});
  }, [license]);

  const clearFieldError = (field) => {
    setFieldErrors((prev) => {
      if (!prev[field]) return prev;
      const next = { ...prev };
      delete next[field];
      return next;
    });
  };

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

  const handleCancel = () => {
    if (isSaving) return;
    setError('');
    setFieldErrors({});
    const cancelHandler = onCancel || onClose || onBack;
    if (cancelHandler) cancelHandler();
  };

  const handleSubmit = async (e) => {
    if (e) e.preventDefault();
    if (isSaving) return;

    const trimmedName = name.trim();
    if (!trimmedName) {
      setError('El nombre de la licencia es obligatorio.');
      setFieldErrors({ name: 'Ingresa un nombre para identificar la licencia.' });
      nameInputRef.current?.focus();
      return;
    }

    const parsedAllocations = Number.parseInt(allocations, 10);
    if (!Number.isFinite(parsedAllocations) || parsedAllocations < minAllocations) {
      setError(
        isEditing && consumedSeats > 0
          ? `El total de cupos debe ser al menos ${minAllocations} (cupos ya consumidos).`
          : 'El total de cupos debe ser al menos 1.'
      );
      setFieldErrors({
        allocations: `Debe ser un número entero mayor o igual a ${minAllocations}.`,
      });
      allocationsInputRef.current?.focus();
      return;
    }

    const parsedValidLength = validlengthdays === '' ? 0 : Number.parseInt(validlengthdays, 10);
    if (!Number.isFinite(parsedValidLength) || parsedValidLength < 0) {
      setError('La duración en días desde confirmación no puede ser negativa.');
      setFieldErrors({ validlengthdays: 'Ingresa 0 para ilimitado o un número positivo.' });
      validLengthInputRef.current?.focus();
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
      setFieldErrors({ expiresafter: 'Debe ser igual o posterior a "Válida desde".' });
      expiresAfterInputRef.current?.focus();
      return;
    }
    if (resolvedCutoffDate > 0 && resolvedCutoffDate < resolvedValidFrom) {
      setError('La fecha de corte no puede ser anterior a la fecha de inicio.');
      setFieldErrors({ cutoffdate: 'Debe ser igual o posterior a "Válida desde".' });
      cutoffDateInputRef.current?.focus();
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
      setFieldErrors({});
      let result;
      if (onSubmit) {
        result = await onSubmit(payload);
      }
      if (onSaved) {
        await onSaved(result ?? payload);
      }
    } catch (err) {
      setError(err?.message || 'No se pudo guardar la licencia por cupos.');
    }
  };

  const isReusable = Number(licensetype) === 1;
  const isActive = Number(status) === 1;
  const parsedAllocationsNum = Number.parseInt(allocations, 10);
  const displayAllocations = Number.isFinite(parsedAllocationsNum) && parsedAllocationsNum >= 0
    ? parsedAllocationsNum
    : 0;
  const parsedValidLengthNum = validlengthdays === '' ? 0 : Number.parseInt(validlengthdays, 10);
  const displayValidLength = Number.isFinite(parsedValidLengthNum) && parsedValidLengthNum >= 0
    ? parsedValidLengthNum
    : 0;
  const linkedCoursesCount = Number(license?.linkedcoursescount ?? 0);
  const hasTemporalRules = Boolean(validfrom || expiresafter || displayValidLength > 0 || cutoffdate);

  const allocationsDescribedBy = [
    isEditing && consumedSeats > 0 ? 'seatlicense-allocations-help' : '',
    fieldErrors.allocations ? 'seatlicense-allocations-error' : '',
  ]
    .filter(Boolean)
    .join(' ') || undefined;

  const validLengthDescribedBy = [
    'seatlicense-validlengthdays-help',
    fieldErrors.validlengthdays ? 'seatlicense-validlengthdays-error' : '',
  ]
    .filter(Boolean)
    .join(' ');

  const cutoffDescribedBy = [
    'seatlicense-cutoffdate-help',
    fieldErrors.cutoffdate ? 'seatlicense-cutoffdate-error' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className="space-y-6 animate-fadeIn">
      {/* Cabecera y Breadcrumb */}
      <header className="flex flex-col gap-4 border-b border-border/70 pb-6">
        <nav aria-label="Breadcrumb" className="flex items-center text-sm font-medium text-muted-foreground flex-wrap gap-y-1">
          <button
            type="button"
            onClick={handleCancel}
            className="flex items-center hover:text-foreground transition-colors"
          >
            <ArrowLeft className="h-4 w-4 mr-1.5" aria-hidden="true" />
            <span>{resolvedParentLabel}</span>
          </button>
          <ChevronRight className="h-4 w-4 mx-2 opacity-50" aria-hidden="true" />
          <span className="text-foreground font-semibold truncate max-w-[320px]">
            {isEditing ? 'Editar licencia' : 'Crear licencia'}
          </span>
        </nav>

        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-start sm:items-center gap-3">
            <div className="p-3 bg-primary/10 text-primary rounded-xl shrink-0">
              <KeyRound className="h-6 w-6" aria-hidden="true" />
            </div>
            <div className="space-y-1">
              <div className="flex items-center gap-2.5 flex-wrap">
                <h1 className="text-2xl font-bold tracking-tight text-foreground">
                  {isEditing ? `Editar licencia: ${license.name}` : 'Nueva Licencia por Cupos'}
                </h1>
                <Badge variant={isReusable ? 'info' : 'secondary'}>
                  {isReusable ? 'Reusable' : 'Standard'}
                </Badge>
                <Badge variant={isActive ? 'success' : 'warning'}>
                  {isActive ? 'Activa' : 'Inactiva'}
                </Badge>
              </div>
              <p className="text-sm text-muted-foreground max-w-2xl">
                Configura la capacidad, modalidad de reutilización y ventana de vigencia de los cupos.
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2.5 shrink-0">
            <Button
              id="seatlicense-form-header-back"
              type="button"
              variant="outline"
              onClick={handleCancel}
              disabled={isSaving}
              disabledReason={isSaving ? 'Operación de guardado en progreso.' : undefined}
              className="gap-1.5"
            >
              <ArrowLeft className="h-4 w-4" aria-hidden="true" />
              <span>Volver</span>
            </Button>
            <Button
              id="seatlicense-form-header-save"
              type="button"
              onClick={handleSubmit}
              disabled={isSaving}
              disabledReason={isSaving ? 'Operación de guardado en progreso.' : undefined}
              className="gap-1.5 font-semibold"
            >
              {isSaving ? (
                <>
                  <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                  <span>Guardando...</span>
                </>
              ) : (
                <>
                  <Save className="h-4 w-4" aria-hidden="true" />
                  <span>{t('common.save', 'Guardar')}</span>
                </>
              )}
            </Button>
          </div>
        </div>
      </header>

      <form id="seat-license-form" onSubmit={handleSubmit} noValidate className="space-y-6">
        {error && (
          <div
            role="alert"
            aria-live="assertive"
            className="p-4 text-xs sm:text-sm font-medium text-destructive bg-destructive/10 border border-destructive/25 rounded-xl flex items-start gap-3"
          >
            <AlertCircle className="h-5 w-5 shrink-0 mt-0.5" aria-hidden="true" />
            <span>{error}</span>
          </div>
        )}

        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          {/* Columna principal */}
          <div className="lg:col-span-7 space-y-6">
            {/* Tarjeta 1: Identidad y Capacidad */}
            <Card className="bg-card/60 backdrop-blur-md border-border/70 shadow-sm">
              <CardHeader className="border-b border-border/50 pb-4 mb-5">
                <div className="flex items-center gap-2.5">
                  <div className="p-2 rounded-lg bg-primary/10 text-primary shrink-0">
                    <KeyRound className="h-4 w-4" aria-hidden="true" />
                  </div>
                  <div>
                    <CardTitle className="text-base">Identidad y Capacidad</CardTitle>
                    <CardDescription className="text-xs">
                      Define el nombre operativo, referencia externa, modalidad de consumo y total de cupos.
                    </CardDescription>
                  </div>
                </div>
              </CardHeader>

              <CardContent className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-name" className="text-xs font-semibold text-foreground block">
                      Nombre de la licencia <span className="text-destructive" aria-hidden="true">*</span>
                    </label>
                    <Input
                      ref={nameInputRef}
                      id="seatlicense-name"
                      value={name}
                      onChange={(e) => {
                        setName(e.target.value);
                        clearFieldError('name');
                      }}
                      placeholder="Ej: Cohorte Corporativa Q1 2026"
                      maxLength={255}
                      required
                      aria-required="true"
                      aria-invalid={Boolean(fieldErrors.name)}
                      aria-describedby={fieldErrors.name ? 'seatlicense-name-error' : undefined}
                      autoFocus={!isEditing}
                    />
                    {fieldErrors.name && (
                      <p id="seatlicense-name-error" className="text-[11px] text-destructive font-medium">
                        {fieldErrors.name}
                      </p>
                    )}
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-reference" className="text-xs font-semibold text-foreground block">
                      Referencia externa (opcional)
                    </label>
                    <Input
                      id="seatlicense-reference"
                      value={reference}
                      onChange={(e) => setReference(e.target.value)}
                      placeholder="Ej: OC-2026-045"
                      maxLength={255}
                      aria-invalid={false}
                    />
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-type" className="text-xs font-semibold text-foreground block">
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
                      aria-invalid={false}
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
                    <label htmlFor="seatlicense-allocations" className="text-xs font-semibold text-foreground block">
                      Total de cupos <span className="text-destructive" aria-hidden="true">*</span>
                    </label>
                    <Input
                      ref={allocationsInputRef}
                      id="seatlicense-allocations"
                      type="number"
                      min={minAllocations}
                      step={1}
                      value={allocations}
                      onChange={(e) => {
                        setAllocations(e.target.value);
                        clearFieldError('allocations');
                      }}
                      required
                      aria-required="true"
                      aria-invalid={Boolean(fieldErrors.allocations)}
                      aria-describedby={allocationsDescribedBy}
                    />
                    {isEditing && consumedSeats > 0 && (
                      <p id="seatlicense-allocations-help" className="text-[11px] text-muted-foreground">
                        Mínimo {minAllocations} según cupos consumidos.
                      </p>
                    )}
                    {fieldErrors.allocations && (
                      <p id="seatlicense-allocations-error" className="text-[11px] text-destructive font-medium">
                        {fieldErrors.allocations}
                      </p>
                    )}
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-status" className="text-xs font-semibold text-foreground block">
                      {t('common.status', 'Estado')}
                    </label>
                    <Select
                      id="seatlicense-status"
                      value={status}
                      onChange={(e) => setStatus(e.target.value)}
                      aria-invalid={false}
                    >
                      <option value="1">Activa</option>
                      <option value="0">Inactiva</option>
                    </Select>
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Tarjeta 2: Vigencia y Reglas de Activación */}
            <Card className="bg-card/60 backdrop-blur-md border-border/70 shadow-sm">
              <CardHeader className="border-b border-border/50 pb-4 mb-5">
                <div className="flex items-center gap-2.5">
                  <div className="p-2 rounded-lg bg-primary/10 text-primary shrink-0">
                    <Calendar className="h-4 w-4" aria-hidden="true" />
                  </div>
                  <div>
                    <CardTitle className="text-base">Vigencia y Reglas de Activación</CardTitle>
                    <CardDescription className="text-xs">
                      Establece las fechas permitidas para activar cupos, su duración por usuario y el corte global.
                    </CardDescription>
                  </div>
                </div>
              </CardHeader>

              <CardContent className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-validfrom" className="text-xs font-semibold text-foreground block">
                      Válida desde (opcional)
                    </label>
                    <Input
                      id="seatlicense-validfrom"
                      type="date"
                      value={validfrom}
                      onChange={(e) => {
                        setValidfrom(e.target.value);
                        clearFieldError('expiresafter');
                        clearFieldError('cutoffdate');
                      }}
                      aria-invalid={false}
                    />
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-expiresafter" className="text-xs font-semibold text-foreground block">
                      Fecha límite de activación (opcional)
                    </label>
                    <Input
                      ref={expiresAfterInputRef}
                      id="seatlicense-expiresafter"
                      type="date"
                      value={expiresafter}
                      onChange={(e) => {
                        setExpiresafter(e.target.value);
                        clearFieldError('expiresafter');
                      }}
                      aria-invalid={Boolean(fieldErrors.expiresafter)}
                      aria-describedby={fieldErrors.expiresafter ? 'seatlicense-expiresafter-error' : undefined}
                    />
                    {fieldErrors.expiresafter && (
                      <p id="seatlicense-expiresafter-error" className="text-[11px] text-destructive font-medium">
                        {fieldErrors.expiresafter}
                      </p>
                    )}
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-validlengthdays" className="text-xs font-semibold text-foreground block">
                      Duración en días desde confirmación
                    </label>
                    <Input
                      ref={validLengthInputRef}
                      id="seatlicense-validlengthdays"
                      type="number"
                      min={0}
                      step={1}
                      value={validlengthdays}
                      onChange={(e) => {
                        setValidlengthdays(e.target.value);
                        clearFieldError('validlengthdays');
                      }}
                      placeholder="0 = sin límite de días"
                      aria-invalid={Boolean(fieldErrors.validlengthdays)}
                      aria-describedby={validLengthDescribedBy}
                    />
                    <p id="seatlicense-validlengthdays-help" className="text-[11px] text-muted-foreground">
                      Inicia cuando el usuario confirma su primer curso (0 = ilimitado).
                    </p>
                    {fieldErrors.validlengthdays && (
                      <p id="seatlicense-validlengthdays-error" className="text-[11px] text-destructive font-medium">
                        {fieldErrors.validlengthdays}
                      </p>
                    )}
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="seatlicense-cutoffdate" className="text-xs font-semibold text-foreground block">
                      Fecha de corte absoluta (opcional)
                    </label>
                    <Input
                      ref={cutoffDateInputRef}
                      id="seatlicense-cutoffdate"
                      type="date"
                      value={cutoffdate}
                      onChange={(e) => {
                        setCutoffdate(e.target.value);
                        clearFieldError('cutoffdate');
                      }}
                      aria-invalid={Boolean(fieldErrors.cutoffdate)}
                      aria-describedby={cutoffDescribedBy}
                    />
                    <p id="seatlicense-cutoffdate-help" className="text-[11px] text-muted-foreground">
                      Fecha máxima en la que expiran todos los asientos activos.
                    </p>
                    {fieldErrors.cutoffdate && (
                      <p id="seatlicense-cutoffdate-error" className="text-[11px] text-destructive font-medium">
                        {fieldErrors.cutoffdate}
                      </p>
                    )}
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>

          {/* Columna lateral */}
          <div className="lg:col-span-5 space-y-6">
            {/* Tarjeta 3: Cursos Iniciales */}
            <Card className="bg-card/60 backdrop-blur-md border-border/70 shadow-sm">
              <CardHeader className="border-b border-border/50 pb-4 mb-5">
                <div className="flex items-center gap-2.5">
                  <div className="p-2 rounded-lg bg-primary/10 text-primary shrink-0">
                    <BookOpen className="h-4 w-4" aria-hidden="true" />
                  </div>
                  <div>
                    <CardTitle className="text-base">
                      {isEditing ? 'Cursos Vinculados' : 'Cursos Iniciales'}
                    </CardTitle>
                    <CardDescription className="text-xs">
                      {isEditing
                        ? 'Los cursos asociados se administran desde el detalle operativo de la licencia.'
                        : 'Asocia opcionalmente los cursos iniciales cubiertos por esta licencia.'}
                    </CardDescription>
                  </div>
                </div>
              </CardHeader>

              <CardContent>
                {!isEditing ? (
                  <InitialCoursesSelector
                    selectedCourses={selectedCourses}
                    onToggleCourse={handleToggleCourse}
                    onRemoveCourse={handleRemoveCourse}
                  />
                ) : (
                  <div className="space-y-3">
                    <div className="p-3.5 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-start gap-2.5 text-xs">
                      <Info className="h-4 w-4 text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" aria-hidden="true" />
                      <div className="space-y-1">
                        <p className="font-semibold text-foreground">
                          {linkedCoursesCount} {linkedCoursesCount === 1 ? 'curso vinculado actualmente' : 'cursos vinculados actualmente'}
                        </p>
                        <p className="text-muted-foreground leading-relaxed">
                          Para vincular o desvincular cursos preservando las matrículas activas, utiliza la pestaña "Cursos vinculados" en el detalle de esta licencia.
                        </p>
                      </div>
                    </div>
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Tarjeta 4: Resumen en vivo */}
            <Card className="bg-card/60 backdrop-blur-md border-border/70 shadow-sm">
              <CardHeader className="border-b border-border/50 pb-4 mb-5">
                <div className="flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2.5">
                    <div className="p-2 rounded-lg bg-primary/10 text-primary shrink-0">
                      <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                    </div>
                    <div>
                      <CardTitle className="text-base">Resumen en vivo</CardTitle>
                      <CardDescription className="text-xs">
                        Vista previa de la configuración actual.
                      </CardDescription>
                    </div>
                  </div>
                </div>
              </CardHeader>

              <CardContent className="space-y-4">
                <dl className="space-y-3 text-xs">
                  <div className="flex items-start justify-between gap-3 pb-2.5 border-b border-border/40">
                    <dt className="text-muted-foreground font-medium">Licencia</dt>
                    <dd className="text-right font-semibold text-foreground min-w-0">
                      <span className="block truncate max-w-[200px]">
                        {name.trim() || 'Sin nombre definido'}
                      </span>
                      {reference.trim() && (
                        <span className="text-[11px] font-mono text-muted-foreground">
                          {reference.trim()}
                        </span>
                      )}
                    </dd>
                  </div>

                  <div className="flex items-center justify-between gap-3 pb-2.5 border-b border-border/40">
                    <dt className="text-muted-foreground font-medium">Modalidad y estado</dt>
                    <dd className="flex items-center gap-1.5 flex-wrap justify-end">
                      <Badge variant={isReusable ? 'info' : 'secondary'}>
                        {isReusable ? 'Reusable' : 'Standard'}
                      </Badge>
                      <Badge variant={isActive ? 'success' : 'warning'}>
                        {isActive ? 'Activa' : 'Inactiva'}
                      </Badge>
                    </dd>
                  </div>

                  <div className="flex items-start justify-between gap-3 pb-2.5 border-b border-border/40">
                    <dt className="text-muted-foreground font-medium">Capacidad de asientos</dt>
                    <dd className="text-right font-semibold text-foreground">
                      <span>{displayAllocations} {displayAllocations === 1 ? 'cupo' : 'cupos'}</span>
                      {isEditing && consumedSeats > 0 && (
                        <span className="block text-[11px] font-normal text-muted-foreground">
                          {consumedSeats} consumido(s) · {Math.max(0, displayAllocations - consumedSeats)} libre(s)
                        </span>
                      )}
                    </dd>
                  </div>

                  <div className="flex items-start justify-between gap-3 pb-2.5 border-b border-border/40">
                    <dt className="text-muted-foreground font-medium flex items-center gap-1">
                      <Clock className="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Vigencia</span>
                    </dt>
                    <dd className="text-right text-foreground space-y-0.5">
                      {!hasTemporalRules ? (
                        <span className="text-muted-foreground">Sin restricción temporal</span>
                      ) : (
                        <>
                          {validfrom && <span className="block">Desde: {validfrom}</span>}
                          {expiresafter && <span className="block">Activar hasta: {expiresafter}</span>}
                          {displayValidLength > 0 && (
                            <span className="block">Duración: {displayValidLength} días</span>
                          )}
                          {cutoffdate && <span className="block">Corte: {cutoffdate}</span>}
                        </>
                      )}
                    </dd>
                  </div>

                  <div className="flex items-center justify-between gap-3">
                    <dt className="text-muted-foreground font-medium">Cursos incluidos</dt>
                    <dd className="font-semibold text-foreground">
                      {isEditing
                        ? `${linkedCoursesCount} ${linkedCoursesCount === 1 ? 'curso vinculado' : 'cursos vinculados'}`
                        : `${selectedCourses.length} ${selectedCourses.length === 1 ? 'curso seleccionado' : 'cursos seleccionados'}`}
                    </dd>
                  </div>
                </dl>

                <div className="rounded-lg bg-muted/40 border border-border/60 p-3 text-[11px] text-muted-foreground flex items-center gap-2">
                  <ShieldCheck className="h-4 w-4 text-primary shrink-0" aria-hidden="true" />
                  <span>
                    1 cupo por usuario (multicurso). {isReusable ? 'Los asientos expirados o revocados vuelven al pool.' : 'Cada asiento confirmado es definitivo.'}
                  </span>
                </div>
              </CardContent>
            </Card>
          </div>
        </div>

        {/* Footer claro */}
        <footer className="rounded-xl border border-border/70 bg-card/60 backdrop-blur-md px-5 py-4 shadow-sm flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-3">
          <p className="text-xs text-muted-foreground">
            Los campos marcados con <span className="text-destructive font-semibold">*</span> son obligatorios.
          </p>
          <div className="flex items-center justify-end gap-2.5">
            <Button
              id="seatlicense-form-footer-cancel"
              type="button"
              variant="outline"
              onClick={handleCancel}
              disabled={isSaving}
              disabledReason={isSaving ? 'Operación de guardado en progreso.' : undefined}
            >
              {t('common.cancel', 'Cancelar')}
            </Button>
            <Button
              id="seatlicense-form-footer-save"
              type="submit"
              disabled={isSaving}
              disabledReason={isSaving ? 'Operación de guardado en progreso.' : undefined}
              className="gap-2 font-semibold"
            >
              {isSaving ? (
                <>
                  <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                  <span>{isEditing ? 'Guardando...' : 'Creando...'}</span>
                </>
              ) : (
                <>
                  <Save className="h-4 w-4" aria-hidden="true" />
                  <span>{isEditing ? 'Guardar cambios' : 'Crear licencia'}</span>
                </>
              )}
            </Button>
          </div>
        </footer>
      </form>
    </div>
  );
}
