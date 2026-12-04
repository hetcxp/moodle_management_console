import React from 'react';
import { useLocation } from 'wouter';
import { useSeatLicensesState } from './seat_licenses/useSeatLicensesState';
import { SeatLicenseDependencyGuardCard } from './seat_licenses/SeatLicenseDependencyGuardCard';
import { SeatLicensesHeader } from './seat_licenses/SeatLicensesHeader';
import { SeatLicensesKpis } from './seat_licenses/SeatLicensesKpis';
import { SeatLicensesTable } from './seat_licenses/SeatLicensesTable';
import { SeatLicenseFormView } from './seat_licenses/SeatLicenseFormView';
import { FilterBar } from '../components/FilterBar';
import { ConfirmDialog } from '../components/ConfirmDialog';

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
        <SeatLicenseDependencyGuardCard
          missing={deps.missing}
          installed={deps.installed}
          onRetry={refetchDeps}
        />
      </div>
    );
  }

  if (formModalOpen) {
    return (
      <SeatLicenseFormView
        license={editingLicense}
        onClose={closeFormModal}
        onCancel={closeFormModal}
        onSubmit={handleSaveLicense}
        submitting={saving}
        saving={saving}
      />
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
