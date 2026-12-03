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
import { Users, Layers, UserPlus, Plus, Trash2, Search, Info, Mail } from 'lucide-react';

const EMPTY_FILTERS = {};

/**
 * Bindings management tab with direct users and linked cohorts sections.
 *
 * @param {Object} props
 */
export function SeatLicenseBindingsTab({
  licenseId = 0,
  users = [],
  cohorts = [],
  loading = false,
  mutating = false,
  selectorTarget: selectorTargetProp,
  onOpenSelector,
  onCloseSelector,
  onBindUsers,
  onUnbindUser,
  onBindCohorts,
  onUnbindCohort,
}) {
  const { addToast } = useToast();
  const bindMutation = useSeatLicenseBind();

  const [localSelectorTarget, setLocalSelectorTarget] = useState(null);
  const [userSearch, setUserSearch] = useState('');
  const [unbindTarget, setUnbindTarget] = useState(null);

  const activeSelectorTarget = selectorTargetProp !== undefined ? selectorTargetProp : localSelectorTarget;
  const isBusy = mutating || bindMutation.isPending;

  const filteredUsers = useMemo(() => {
    const term = userSearch.trim().toLowerCase();
    if (!term) return users;
    return users.filter((u) => (
      (u.fullname && u.fullname.toLowerCase().includes(term))
      || (u.email && u.email.toLowerCase().includes(term))
      || (u.username && u.username.toLowerCase().includes(term))
    ));
  }, [users, userSearch]);

  const handleOpenSelector = (target) => {
    if (onOpenSelector) {
      onOpenSelector(target);
      return;
    }
    setLocalSelectorTarget(target);
  };

  const handleCloseSelector = () => {
    if (onCloseSelector) {
      onCloseSelector();
      return;
    }
    setLocalSelectorTarget(null);
  };

  const handleSelectEntities = async (selectedIds) => {
    const cleanIds = Array.from(
      new Set((selectedIds || []).map((id) => Number(id)).filter((id) => id > 0))
    );
    if (cleanIds.length === 0) return;

    if (activeSelectorTarget === 'users') {
      if (onBindUsers) {
        await onBindUsers(cleanIds);
        return;
      }
      if (!licenseId) return;
      try {
        const res = await bindMutation.mutateAsync({
          action: 'bind',
          target: 'users',
          licenseid: Number(licenseId),
          targetids: cleanIds,
        });
        addToast({
          type: 'success',
          title: 'Usuarios vinculados a la licencia',
          description: `${res?.affectedusers ?? cleanIds.length} usuario(s) vinculados • ${res?.affectedallocations ?? 0} asignaciones pendientes generadas.`,
        });
      } catch (err) {
        addToast({
          type: 'error',
          title: 'Error al vincular usuarios',
          description: err?.message || 'No se pudieron vincular los usuarios seleccionados.',
        });
      }
      return;
    }

    if (activeSelectorTarget === 'cohorts') {
      if (onBindCohorts) {
        await onBindCohorts(cleanIds);
        return;
      }
      if (!licenseId) return;
      try {
        const res = await bindMutation.mutateAsync({
          action: 'bind',
          target: 'cohorts',
          licenseid: Number(licenseId),
          targetids: cleanIds,
        });
        addToast({
          type: 'success',
          title: 'Cohortes vinculadas a la licencia',
          description: `${res?.affectedusers ?? 0} miembro(s) sincronizados • ${res?.affectedallocations ?? 0} asignaciones pendientes generadas.`,
        });
      } catch (err) {
        addToast({
          type: 'error',
          title: 'Error al vincular cohortes',
          description: err?.message || 'No se pudieron vincular las cohortes seleccionadas.',
        });
      }
    }
  };

  const handleConfirmUnbind = async () => {
    if (!unbindTarget) return;

    if (unbindTarget.target === 'users') {
      if (onUnbindUser) {
        await onUnbindUser(unbindTarget.id);
        setUnbindTarget(null);
        return;
      }
      if (licenseId) {
        try {
          const res = await bindMutation.mutateAsync({
            action: 'unbind',
            target: 'users',
            licenseid: Number(licenseId),
            targetids: [unbindTarget.id],
          });
          addToast({
            type: 'info',
            title: 'Usuario desvinculado',
            description: res?.affectedallocations > 0
              ? `Se retiraron ${res.affectedallocations} asignaciones pendientes sin confirmar.`
              : 'El vínculo directo del usuario fue retirado.',
          });
        } catch (err) {
          addToast({
            type: 'error',
            title: 'Error al desvincular usuario',
            description: err?.message || 'No se pudo desvincular al usuario.',
          });
          return;
        }
      }
      setUnbindTarget(null);
      return;
    }

    if (unbindTarget.target === 'cohorts') {
      if (onUnbindCohort) {
        await onUnbindCohort(unbindTarget.id);
        setUnbindTarget(null);
        return;
      }
      if (licenseId) {
        try {
          const res = await bindMutation.mutateAsync({
            action: 'unbind',
            target: 'cohorts',
            licenseid: Number(licenseId),
            targetids: [unbindTarget.id],
          });
          addToast({
            type: 'info',
            title: 'Cohorte desvinculada',
            description: res?.affectedallocations > 0
              ? `Se retiraron ${res.affectedallocations} asignaciones pendientes sin confirmar.`
              : 'La cohorte fue desvinculada de la licencia.',
          });
        } catch (err) {
          addToast({
            type: 'error',
            title: 'Error al desvincular cohorte',
            description: err?.message || 'No se pudo desvincular la cohorte.',
          });
          return;
        }
      }
      setUnbindTarget(null);
    }
  };

  const unbindDialogTitle = unbindTarget?.target === 'cohorts'
    ? 'Desvincular cohorte de la licencia'
    : 'Desvincular usuario de la licencia';

  const unbindDialogDescription = unbindTarget
    ? (unbindTarget.target === 'cohorts'
      ? `¿Estás seguro de desvincular la cohorte "${unbindTarget.label}"? Se revocarán únicamente las asignaciones pendientes de sus miembros que no tengan otro vínculo activo en esta licencia.`
      : `¿Estás seguro de desvincular a "${unbindTarget.label}" de la licencia? Se revocarán sus asignaciones pendientes de confirmar si no pertenece también a una cohorte vinculada; los cupos ya confirmados se conservan.`)
    : '';

  return (
    <div className="space-y-8">
      {/* Nota informativa de acceso diferido y sincronización de cohortes */}
      <div className="p-4 rounded-xl bg-blue-500/10 border border-blue-500/25 flex items-start gap-3 text-sm text-foreground">
        <Info className="h-5 w-5 text-blue-500 shrink-0 mt-0.5" aria-hidden="true" />
        <div className="space-y-1">
          <p className="font-semibold text-blue-600 dark:text-blue-400">
            Asignación sin matrícula inmediata y sincronización por cohorte
          </p>
          <p className="text-xs text-muted-foreground leading-relaxed">
            Los usuarios vinculados no verán los cursos en <span className="font-semibold text-foreground">Mis cursos</span> hasta que abran cada curso y confirmen el uso de su licencia. Cada persona consume un único cupo al activar su primer curso; los nuevos miembros que ingresen a cohortes vinculadas se sincronizan automáticamente.
          </p>
        </div>
      </div>

      {/* Sección 1: Usuarios vinculados directamente */}
      <section aria-labelledby="direct-users-heading" className="space-y-4">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <h3 id="direct-users-heading" className="text-sm font-bold text-foreground">
              Usuarios vinculados directamente
            </h3>
            <Badge variant="secondary">{users.length}</Badge>
          </div>

          <div className="flex items-center gap-2">
            {users.length > 0 && (
              <div className="relative w-56">
                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" aria-hidden="true" />
                <Input
                  value={userSearch}
                  onChange={(e) => setUserSearch(e.target.value)}
                  placeholder="Buscar usuario..."
                  aria-label="Buscar usuario vinculado"
                  className="pl-8 h-9 text-xs"
                />
              </div>
            )}

            <LicensedActionButton
              variant="default"
              size="sm"
              onClick={() => handleOpenSelector('users')}
              disabled={isBusy}
              title="Vincular usuarios"
              className="flex items-center gap-1.5 text-xs"
            >
              <UserPlus className="h-3.5 w-3.5" aria-hidden="true" />
              Vincular usuarios
            </LicensedActionButton>
          </div>
        </div>

        {filteredUsers.length === 0 ? (
          <Card className="p-8 text-center border-dashed">
            <Users className="h-8 w-8 text-muted-foreground mx-auto mb-2 opacity-50" aria-hidden="true" />
            <p className="text-sm font-medium text-foreground">
              {userSearch
                ? 'No se encontraron usuarios vinculados que coincidan con la búsqueda'
                : 'No hay usuarios vinculados directamente a esta licencia'}
            </p>
            <p className="text-xs text-muted-foreground mt-1 mb-4">
              Asigna usuarios individuales para que puedan confirmar su cupo al ingresar a los cursos vinculados.
            </p>
            {!userSearch && (
              <LicensedActionButton
                variant="outline"
                size="sm"
                onClick={() => handleOpenSelector('users')}
                disabled={isBusy}
                title="Vincular usuarios"
                className="inline-flex items-center gap-1.5 text-xs"
              >
                <UserPlus className="h-3.5 w-3.5" aria-hidden="true" />
                Vincular usuarios
              </LicensedActionButton>
            )}
          </Card>
        ) : (
          <div className="border border-border rounded-xl overflow-hidden shadow-sm bg-card">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs text-foreground" aria-busy={loading}>
                <thead className="bg-muted/50 border-b border-border text-muted-foreground uppercase text-[10px] tracking-wider font-semibold">
                  <tr>
                    <th scope="col" className="px-4 py-3">Usuario</th>
                    <th scope="col" className="px-4 py-3">Estado cuenta</th>
                    <th scope="col" className="px-4 py-3">Vinculado el</th>
                    <th scope="col" className="px-4 py-3 text-right">Acciones</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {filteredUsers.map((u) => (
                    <tr key={u.id || u.userid} className="hover:bg-muted/30 transition-colors">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <div className="h-8 w-8 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold text-xs uppercase shrink-0">
                            {u.fullname ? u.fullname.charAt(0) : 'U'}
                          </div>
                          <div className="min-w-0">
                            <Link
                              href={`/users/${u.userid}`}
                              className="font-semibold text-foreground hover:text-primary hover:underline transition-colors block truncate"
                            >
                              {u.fullname}
                            </Link>
                            <p className="text-muted-foreground flex items-center gap-1 text-[11px] truncate">
                              <Mail className="h-3 w-3 shrink-0" aria-hidden="true" />
                              <span className="truncate">{u.email || u.username}</span>
                            </p>
                          </div>
                        </div>
                      </td>

                      <td className="px-4 py-3">
                        <Badge
                          variant={Number(u.suspended) === 0 ? 'success' : 'warning'}
                          className="text-[10px]"
                        >
                          {Number(u.suspended) === 0 ? 'Activo' : 'Suspendido'}
                        </Badge>
                      </td>

                      <td className="px-4 py-3 text-muted-foreground whitespace-nowrap">
                        {u.timecreated > 0 ? formatDateOnly(u.timecreated) : '—'}
                      </td>

                      <td className="px-4 py-3 text-right whitespace-nowrap">
                        <LicensedActionButton
                          variant="ghost"
                          size="sm"
                          disabled={isBusy}
                          title={`Desvincular a ${u.fullname}`}
                          onClick={() => setUnbindTarget({
                            target: 'users',
                            id: Number(u.userid),
                            label: u.fullname || u.username,
                          })}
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
      </section>

      {/* Sección 2: Cohortes vinculadas */}
      <section aria-labelledby="linked-cohorts-heading" className="space-y-4">
        <div className="flex items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <h3 id="linked-cohorts-heading" className="text-sm font-bold text-foreground">
              Cohortes vinculadas
            </h3>
            <Badge variant="secondary">{cohorts.length}</Badge>
          </div>

          <LicensedActionButton
            variant="outline"
            size="sm"
            onClick={() => handleOpenSelector('cohorts')}
            disabled={isBusy}
            title="Vincular cohortes"
            className="flex items-center gap-1.5 text-xs"
          >
            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
            Vincular cohortes
          </LicensedActionButton>
        </div>

        {cohorts.length === 0 ? (
          <Card className="p-8 text-center border-dashed">
            <Layers className="h-8 w-8 text-muted-foreground mx-auto mb-2 opacity-50" aria-hidden="true" />
            <p className="text-sm font-medium text-foreground">
              No hay cohortes vinculadas a esta licencia
            </p>
            <p className="text-xs text-muted-foreground mt-1 mb-4">
              Vincula cohortes para propagar automáticamente la elegibilidad de licencia a todos sus miembros actuales y futuros.
            </p>
            <LicensedActionButton
              variant="outline"
              size="sm"
              onClick={() => handleOpenSelector('cohorts')}
              disabled={isBusy}
              title="Vincular cohortes"
              className="inline-flex items-center gap-1.5 text-xs"
            >
              <Plus className="h-3.5 w-3.5" aria-hidden="true" />
              Vincular cohortes
            </LicensedActionButton>
          </Card>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {cohorts.map((cohort) => (
              <Card
                key={cohort.id || cohort.cohortid}
                className="p-4 flex items-center justify-between gap-3"
              >
                <div className="space-y-1 min-w-0">
                  <div className="text-sm font-bold text-foreground flex items-center gap-2 min-w-0">
                    <Layers className="h-4 w-4 text-primary shrink-0" aria-hidden="true" />
                    <Link
                      href={`/cohorts/${cohort.cohortid}`}
                      className="truncate hover:text-primary hover:underline transition-colors"
                    >
                      {cohort.name}
                    </Link>
                    {cohort.idnumber && (
                      <Badge variant="outline" className="text-[10px] font-mono shrink-0">
                        {cohort.idnumber}
                      </Badge>
                    )}
                  </div>
                  <div className="text-xs text-muted-foreground flex items-center gap-3 flex-wrap">
                    <span className="inline-flex items-center gap-1.5">
                      <Users className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                      {cohort.memberscount ?? 0}{' '}
                      {(cohort.memberscount ?? 0) === 1 ? 'miembro' : 'miembros'}
                    </span>
                    {cohort.timecreated > 0 && (
                      <>
                        <span>•</span>
                        <span>Vinculada: {formatDateOnly(cohort.timecreated)}</span>
                      </>
                    )}
                  </div>
                </div>

                <LicensedActionButton
                  variant="ghost"
                  size="sm"
                  disabled={isBusy}
                  title={`Desvincular cohorte ${cohort.name}`}
                  onClick={() => setUnbindTarget({
                    target: 'cohorts',
                    id: Number(cohort.cohortid),
                    label: cohort.name,
                  })}
                  className="text-destructive hover:text-destructive hover:bg-destructive/10 text-xs shrink-0"
                >
                  <Trash2 className="h-3.5 w-3.5 mr-1" aria-hidden="true" />
                  Desvincular
                </LicensedActionButton>
              </Card>
            ))}
          </div>
        )}
      </section>

      <SelectorModal
        open={activeSelectorTarget === 'users' || activeSelectorTarget === 'cohorts'}
        onClose={handleCloseSelector}
        title={
          activeSelectorTarget === 'cohorts'
            ? 'Vincular cohortes a la licencia'
            : 'Vincular usuarios a la licencia'
        }
        entityType={activeSelectorTarget === 'cohorts' ? 'cohorts' : 'users'}
        multiple={true}
        extraFilters={EMPTY_FILTERS}
        onSelect={handleSelectEntities}
      />

      <ConfirmDialog
        open={Boolean(unbindTarget)}
        onClose={() => setUnbindTarget(null)}
        onConfirm={handleConfirmUnbind}
        title={unbindDialogTitle}
        description={unbindDialogDescription}
        confirmText="Desvincular"
        cancelText="Cancelar"
        variant="destructive"
        loading={isBusy}
      />
    </div>
  );
}
