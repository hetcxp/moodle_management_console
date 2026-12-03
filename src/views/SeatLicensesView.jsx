import React from 'react';
import { useLocation } from 'wouter';
import { AlertTriangle, ExternalLink, RotateCw } from 'lucide-react';
import { useSeatLicensesState } from './seat_licenses/useSeatLicensesState';
import { SeatLicensesHeader } from './seat_licenses/SeatLicensesHeader';
import { SeatLicensesKpis } from './seat_licenses/SeatLicensesKpis';
import { SeatLicensesTable } from './seat_licenses/SeatLicensesTable';
import { SeatLicenseFormModal } from './seat_licenses/SeatLicenseFormModal';
import { FilterBar } from '../components/FilterBar';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { Card } from '../components/ui/Card';
import { Badge } from '../components/ui/Badge';
import { Button } from '../components/ui/Button';

function DependencyGuardCard({ missing = [], installed = false, onRetry }) {
  if (!missing || missing.length === 0) {
    return null;
  }

  return (
    <Card className="border-destructive/40 bg-destructive/10 p-6 shadow-sm">
      <div className="flex flex-col sm:flex-row items-start gap-4">
        <div className="p-3 rounded-full bg-destructive/20 text-destructive shrink-0">
          <AlertTriangle className="h-6 w-6" aria-hidden="true" />
        </div>
        <div className="space-y-3 flex-1">
          <div>
            <h2 className="text-lg font-bold text-destructive">
              Dependencia de Moodle requerida no disponible
            </h2>
            <p className="text-sm text-muted-foreground mt-1">
              {installed
                ? 'El plugin enrol_seatlicense está instalado en Moodle, pero actualmente se encuentra deshabilitado para nuevas matrículas.'
                : 'El módulo de Licencias por Cupos requiere tener instalado y habilitado el plugin enrol_seatlicense en Moodle para funcionar correctamente.'}
            </p>
          </div>

          <div className="flex flex-wrap gap-3 pt-1">
            {missing.map((plugin) => (
              <div
                key={plugin}
                className="flex items-center gap-2 bg-background border border-destructive/30 rounded-lg p-3"
              >
                <Badge variant="destructive" className="font-mono text-xs">
                  {plugin}
                </Badge>
                <a
                  href={`https://moodle.org/plugins/browse.php?list=${plugin}`}
                  target="_blank"
                  rel="noreferrer noopener"
                  className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                >
                  Documentación de plugins <ExternalLink className="h-3 w-3" aria-hidden="true" />
                </a>
              </div>
            ))}
          </div>

          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
            <p className="text-xs text-muted-foreground">
              Instala o habilita <span className="font-mono font-semibold text-foreground">enrol_seatlicense</span> en Administración del sitio → Extensiones → Matriculación → Gestionar plugins de matriculación.
            </p>
            {onRetry && (
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={onRetry}
                className="gap-1.5 shrink-0 bg-background"
              >
                <RotateCw className="h-3.5 w-3.5" aria-hidden="true" />
                <span>Reverificar</span>
              </Button>
            )}
          </div>
        </div>
      </div>
    </Card>
  );
}

export function SeatLicensesView({ onNavigateToDetail }) {
  const [, setLocation] = useLocation();
  const {
    deps,
    items,
    total,
    kpis,
    loading,
    hasManagePerm,
    page,
    perpage,
    search,
    status,
    licensetype,
    formModalOpen,
    editingLicense,
    deleteConfirmOpen,
    licenseToDelete,
    deleteError,
    saving,
    deleteLoading,
    setPage,
    handleSearchChange,
    handleStatusChange,
    handleLicenseTypeChange,
    openCreateModal,
    openEditModal,
    closeFormModal,
    handleSaveLicense,
    handleDeleteRequest,
    closeDeleteConfirm,
    handleConfirmDelete,
    refetch,
    refetchDeps,
  } = useSeatLicensesState();

  const handleNavigateToDetail = (row) => {
    if (!row?.id) return;
    if (onNavigateToDetail) {
      onNavigateToDetail('seat-license', row.id);
    } else {
      setLocation(`/seat-licenses/${row.id}`);
    }
  };

  if (deps?.missing?.length > 0) {
    return (
      <div className="space-y-6 animate-fadeIn">
        <DependencyGuardCard
          missing={deps.missing}
          installed={deps.installed}
          onRetry={refetchDeps}
        />
      </div>
    );
  }

  return (
    <div className="space-y-6 animate-fadeIn">
      <SeatLicensesHeader
        totalCount={total}
        loading={loading}
        hasManagePerm={hasManagePerm}
        onRefresh={refetch}
        onCreate={openCreateModal}
      />

      <SeatLicensesKpis
        kpis={kpis}
        loading={loading}
      />

      <FilterBar
        searchValue={search}
        onSearchChange={handleSearchChange}
        searchPlaceholder="Buscar por nombre o referencia de licencia..."
        totalCount={total}
        onRefresh={refetch}
        loading={loading}
        filters={[
          {
            id: 'licensetype',
            label: 'Tipo de licencia',
            value: String(licensetype),
            onChange: handleLicenseTypeChange,
            options: [
              { label: 'Todos los tipos', value: '-1' },
              { label: 'Standard', value: '0' },
              { label: 'Reusable', value: '1' },
            ],
          },
          {
            id: 'status',
            label: 'Estado',
            value: String(status),
            onChange: handleStatusChange,
            options: [
              { label: 'Todos los estados', value: '-1' },
              { label: 'Activas', value: '1' },
              { label: 'Inactivas', value: '0' },
            ],
          },
        ]}
      />

      <SeatLicensesTable
        licenses={items}
        loading={loading}
        totalCount={total}
        page={page}
        perPage={perpage}
        hasManagePerm={hasManagePerm}
        onPageChange={setPage}
        onRowClick={handleNavigateToDetail}
        onViewDetail={handleNavigateToDetail}
        onEdit={openEditModal}
        onDelete={handleDeleteRequest}
      />

      <SeatLicenseFormModal
        open={formModalOpen}
        license={editingLicense}
        onClose={closeFormModal}
        onSubmit={handleSaveLicense}
        submitting={saving}
      />

      <ConfirmDialog
        open={deleteConfirmOpen}
        onClose={closeDeleteConfirm}
        onConfirm={handleConfirmDelete}
        title="Eliminar Licencia por Cupos"
        description={
          licenseToDelete
            ? `¿Confirmas que deseas eliminar permanentemente la licencia "${licenseToDelete.name}"? Esta acción no se puede deshacer.`
            : '¿Confirmas que deseas eliminar permanentemente esta licencia?'
        }
        error={deleteError}
        confirmText="Eliminar Licencia"
        loading={deleteLoading}
        variant="destructive"
      />
    </div>
  );
}
