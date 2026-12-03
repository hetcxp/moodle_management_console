import React from 'react';
import { Link } from 'wouter';
import {
  BookOpen,
  Users,
  Layers,
  Calendar,
  Eye,
  Pencil,
  Trash2,
  Clock,
} from 'lucide-react';
import { DataTable } from '../../components/DataTable';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { LicensedActionButton } from '../../components/PermissionGate';
import { formatDateOnly } from '../../lib/utils';

function formatLicenseValidity(row) {
  const parts = [];
  if (Number(row.validfrom) > 0) {
    parts.push(`Desde ${formatDateOnly(row.validfrom)}`);
  }
  if (Number(row.expiresafter) > 0) {
    parts.push(`Activar hasta ${formatDateOnly(row.expiresafter)}`);
  }
  if (Number(row.validlengthdays) > 0) {
    parts.push(`${row.validlengthdays} días de vigencia`);
  }
  if (Number(row.cutoffdate) > 0) {
    parts.push(`Corte ${formatDateOnly(row.cutoffdate)}`);
  }
  return parts;
}

export function SeatLicensesTable({
  licenses = [],
  loading = false,
  totalCount = 0,
  page = 0,
  perPage = 20,
  hasManagePerm = true,
  onPageChange,
  onRowClick,
  onViewDetail,
  onEdit,
  onDelete,
}) {
  const columns = [
    {
      header: 'Licencia',
      sortKey: 'name',
      className: 'min-w-[220px]',
      cell: (row) => (
        <div className="space-y-1">
          <Link
            href={`/seat-licenses/${row.id}`}
            onClick={(e) => e.stopPropagation()}
            className="font-semibold text-foreground hover:text-primary transition-colors hover:underline focus-visible:outline-none focus-visible:underline block"
          >
            {row.name}
          </Link>
          <div className="flex items-center gap-2 flex-wrap">
            {row.reference ? (
              <span className="text-xs text-muted-foreground font-mono bg-muted/60 px-1.5 py-0.5 rounded">
                {row.reference}
              </span>
            ) : (
              <span className="text-xs text-muted-foreground">Sin referencia</span>
            )}
          </div>
        </div>
      ),
    },
    {
      header: 'Tipo',
      sortKey: 'licensetype',
      cell: (row) => {
        const isReusable = Number(row.licensetype) === 1;
        return (
          <Badge variant={isReusable ? 'info' : 'secondary'}>
            {isReusable ? 'Reusable' : 'Standard'}
          </Badge>
        );
      },
    },
    {
      header: 'Cursos y Vínculos',
      className: 'min-w-[175px]',
      cell: (row) => {
        const coursesCount = Number(row.linkedcoursescount ?? 0);
        const usersCount = Number(row.linkeduserscount ?? 0);
        const cohortsCount = Number(row.linkedcohortscount ?? 0);
        return (
          <div className="flex flex-col gap-1 text-xs">
            <div className="flex items-center gap-1.5 font-semibold text-foreground">
              <BookOpen className="h-3.5 w-3.5 text-primary shrink-0" aria-hidden="true" />
              <span>
                {coursesCount} {coursesCount === 1 ? 'curso vinculado' : 'cursos vinculados'}
              </span>
            </div>
            <div className="flex items-center gap-1.5 text-muted-foreground">
              <Users className="h-3 w-3 shrink-0" aria-hidden="true" />
              <span>{usersCount} usuarios</span>
              <span aria-hidden="true">·</span>
              <Layers className="h-3 w-3 shrink-0" aria-hidden="true" />
              <span>{cohortsCount} cohortes</span>
            </div>
          </div>
        );
      },
    },
    {
      header: 'Ocupación de Cupos',
      className: 'min-w-[200px]',
      cell: (row) => {
        const allocations = Number(row.allocations ?? 0);
        const inuse = Number(row.inuseseats ?? 0);
        const consumed = Number(row.consumedseats ?? 0);
        const pending = Number(row.pendingusers ?? 0);
        const available = Number(row.availableseats ?? 0);
        const isReusable = Number(row.licensetype) === 1;
        const usedForBar = isReusable ? inuse : consumed;
        const pct = allocations > 0 ? Math.min(100, Math.round((usedForBar / allocations) * 100)) : 0;

        let barColor = 'bg-primary';
        if (pct >= 90) {
          barColor = 'bg-rose-500';
        } else if (pct >= 70) {
          barColor = 'bg-amber-500';
        } else if (inuse > 0) {
          barColor = 'bg-emerald-500';
        }

        return (
          <div className="space-y-1.5">
            <div className="flex items-center justify-between text-xs">
              <span className="font-semibold text-foreground">
                {inuse} / {allocations} en uso
              </span>
              <span className="text-muted-foreground font-medium">{pct}%</span>
            </div>
            <div
              role="progressbar"
              aria-valuenow={pct}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-label={`Ocupación de cupos de ${row.name}: ${pct}%`}
              className="h-1.5 w-full rounded-full bg-muted overflow-hidden"
            >
              <div
                className={`h-full rounded-full transition-all duration-300 ${barColor}`}
                style={{ width: `${pct}%` }}
              />
            </div>
            <div className="flex items-center gap-2 text-[11px] text-muted-foreground flex-wrap">
              <span className="text-amber-600 dark:text-amber-400 font-medium">
                {pending} pendientes
              </span>
              <span aria-hidden="true">·</span>
              <span className="text-emerald-600 dark:text-emerald-400 font-medium">
                {available} libres
              </span>
            </div>
          </div>
        );
      },
    },
    {
      header: 'Vigencia y Estado',
      className: 'min-w-[190px]',
      cell: (row) => {
        const isActive = Number(row.status) === 1;
        const validityParts = formatLicenseValidity(row);
        return (
          <div className="space-y-1.5">
            <div>
              <Badge variant={isActive ? 'success' : 'warning'}>
                {isActive ? 'Activa' : 'Inactiva'}
              </Badge>
            </div>
            {validityParts.length === 0 ? (
              <div className="flex items-center gap-1 text-[11px] text-muted-foreground">
                <Clock className="h-3 w-3 shrink-0" aria-hidden="true" />
                <span>Sin límite temporal</span>
              </div>
            ) : (
              <div className="space-y-0.5 text-[11px] text-muted-foreground">
                {validityParts.map((part) => (
                  <div key={part} className="flex items-center gap-1">
                    <Calendar className="h-3 w-3 shrink-0 opacity-75" aria-hidden="true" />
                    <span>{part}</span>
                  </div>
                ))}
              </div>
            )}
          </div>
        );
      },
    },
    {
      header: 'Acciones',
      className: 'text-right',
      cell: (row) => {
        const consumed = Number(row.consumedseats ?? 0);
        const cannotDelete = consumed > 0;
        const deleteReason = `No se puede eliminar: la licencia tiene ${consumed} cupo(s) consumidos o en uso`;

        return (
          <div className="flex items-center justify-end gap-1">
            <Button
              type="button"
              variant="ghost"
              size="icon"
              className="h-8 w-8 text-muted-foreground hover:text-foreground"
              title="Ver detalle de titulares y vínculos"
              aria-label={`Ver detalle de ${row.name}`}
              onClick={(e) => {
                e.stopPropagation();
                if (onViewDetail) {
                  onViewDetail(row);
                } else if (onRowClick) {
                  onRowClick(row);
                }
              }}
            >
              <Eye className="h-4 w-4" aria-hidden="true" />
            </Button>

            {hasManagePerm && onEdit && (
              <LicensedActionButton
                capability="can_config_site"
                type="button"
                variant="ghost"
                size="icon"
                className="h-8 w-8 text-muted-foreground hover:text-foreground"
                title="Editar licencia"
                aria-label={`Editar licencia ${row.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  onEdit(row);
                }}
              >
                <Pencil className="h-4 w-4" aria-hidden="true" />
              </LicensedActionButton>
            )}

            {hasManagePerm && onDelete && (
              <LicensedActionButton
                capability="can_config_site"
                type="button"
                variant="ghost"
                size="icon"
                className={`h-8 w-8 ${
                  cannotDelete
                    ? 'opacity-40 cursor-not-allowed text-muted-foreground'
                    : 'text-destructive hover:text-destructive hover:bg-destructive/10'
                }`}
                disabled={cannotDelete}
                disabledReason={cannotDelete ? deleteReason : undefined}
                title={cannotDelete ? deleteReason : 'Eliminar licencia'}
                aria-label={`Eliminar licencia ${row.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  if (!cannotDelete) {
                    onDelete(row);
                  }
                }}
              >
                <Trash2 className="h-4 w-4" aria-hidden="true" />
              </LicensedActionButton>
            )}
          </div>
        );
      },
    },
  ];

  return (
    <DataTable
      columns={columns}
      data={licenses}
      loading={loading}
      totalCount={totalCount}
      page={page}
      perPage={perPage}
      onPageChange={onPageChange}
      onFilterChange={() => {}}
      onRowClick={onRowClick}
      emptyMessage="No se encontraron licencias por cupos con los filtros seleccionados"
    />
  );
}
