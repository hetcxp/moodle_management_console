import React from 'react';
import { KeyRound, Plus, RotateCw } from 'lucide-react';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { LicensedActionButton } from '../../components/PermissionGate';

export function SeatLicensesHeader({
  totalCount = 0,
  loading = false,
  hasManagePerm = true,
  onRefresh,
  onCreate,
}) {
  return (
    <header className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div className="space-y-1">
        <div className="flex items-center gap-3 flex-wrap">
          <div className="p-2 rounded-xl bg-primary/10 text-primary shrink-0">
            <KeyRound className="h-5 w-5" aria-hidden="true" />
          </div>
          <h1 className="text-2xl font-black tracking-tight text-foreground">
            Licencias por Cupos
          </h1>
          <Badge variant="secondary">
            {totalCount} {totalCount === 1 ? 'licencia' : 'licencias'}
          </Badge>
        </div>
        <p className="text-sm text-muted-foreground max-w-3xl">
          Gestiona bolsas de cupos para cursos vinculados: cada usuario consume 1 único cupo para todos los cursos de la licencia y su matrícula se activa al confirmar dentro de cada curso.
        </p>
      </div>

      <div className="flex flex-wrap items-center gap-2 shrink-0">
        {onRefresh && (
          <Button
            type="button"
            variant="outline"
            onClick={onRefresh}
            disabled={loading}
            aria-busy={loading}
            aria-label="Refrescar inventario de licencias"
            className="gap-2 h-10 bg-background/80"
          >
            <RotateCw
              className={`h-4 w-4 ${loading ? 'animate-spin text-primary' : 'text-muted-foreground'}`}
              aria-hidden="true"
            />
            <span>Refrescar</span>
          </Button>
        )}

        {hasManagePerm && onCreate && (
          <LicensedActionButton
            capability="can_config_site"
            type="button"
            variant="default"
            onClick={onCreate}
            className="gap-2 h-10 shadow-sm font-semibold"
          >
            <Plus className="h-4 w-4" aria-hidden="true" />
            <span>Nueva licencia</span>
          </LicensedActionButton>
        )}
      </div>
    </header>
  );
}
