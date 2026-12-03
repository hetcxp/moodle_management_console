import React, { useMemo } from 'react';
import {
  KeyRound,
  UserCheck,
  Clock,
  CheckCircle2,
  Layers,
  Users,
  ShieldCheck,
  AlertTriangle,
} from 'lucide-react';
import { KpiGrid } from '../../components/KpiGrid';
import { useHelp } from '../../context/HelpContext';

export function SeatLicensesKpis({ kpis, loading = false }) {
  const { helpData } = useHelp();

  const items = useMemo(() => {
    const totallicenses = Number(kpis?.totallicenses ?? 0);
    const totalseats = Number(kpis?.totalseats ?? 0);
    const inuseseats = Number(kpis?.inuseseats ?? 0);
    const pendingusers = Number(kpis?.pendingusers ?? 0);
    const availableseats = Number(kpis?.availableseats ?? 0);
    const expiredseats = Number(kpis?.expiredseats ?? 0);

    const breakdown = kpis?.usagebreakdown || {};
    const standardActive = Number(breakdown.standard ?? 0);
    const reusableActive = Number(breakdown.reusable ?? 0);
    const directSource = Number(breakdown.directsource ?? 0);
    const cohortSource = Number(breakdown.cohortsource ?? 0);

    const occupancyPct = totalseats > 0
      ? Math.min(100, Math.round((inuseseats / totalseats) * 100))
      : 0;
    const availablePct = totalseats > 0
      ? Math.min(100, Math.round((availableseats / totalseats) * 100))
      : 0;

    return [
      {
        title: 'Cupos Totales',
        value: totalseats,
        icon: KeyRound,
        color: 'from-blue-500 to-indigo-600',
        badgeColor: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
        details: [
          {
            label: 'Licencias activas/registradas',
            value: totallicenses,
            icon: Layers,
            textClass: 'text-foreground',
          },
          {
            label: 'Regla de consumo',
            value: '1 cupo / usuario',
            icon: ShieldCheck,
            textClass: 'text-blue-600 dark:text-blue-400',
          },
        ],
      },
      {
        title: 'En Uso Confirmado',
        value: inuseseats,
        icon: UserCheck,
        color: 'from-emerald-500 to-teal-600',
        badgeColor: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        progress: occupancyPct,
        details: [
          {
            label: 'Standard / Reusable',
            value: `${standardActive.toLocaleString()} / ${reusableActive.toLocaleString()}`,
            icon: Layers,
            textClass: 'text-emerald-600 dark:text-emerald-400',
          },
          {
            label: 'Directo / Cohorte',
            value: `${directSource.toLocaleString()} / ${cohortSource.toLocaleString()}`,
            icon: Users,
            textClass: 'text-foreground',
          },
        ],
      },
      {
        title: 'Pendientes de Confirmar',
        value: pendingusers,
        icon: Clock,
        color: 'from-amber-500 to-orange-500',
        badgeColor: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
        details: [
          {
            label: 'Sin confirmar 1er curso',
            value: pendingusers,
            icon: Clock,
            textClass: 'text-amber-600 dark:text-amber-400',
          },
          {
            label: 'Cupos descontados aún',
            value: 0,
            textClass: 'text-muted-foreground',
          },
        ],
      },
      {
        title: 'Disponibles / Expirados',
        value: availableseats,
        icon: CheckCircle2,
        color: 'from-violet-500 to-purple-600',
        badgeColor: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
        progress: availablePct,
        details: [
          {
            label: 'Cupos expirados',
            value: expiredseats,
            icon: AlertTriangle,
            textClass: expiredseats > 0
              ? 'text-rose-600 dark:text-rose-400'
              : 'text-muted-foreground',
          },
          {
            label: 'Libres para asignar',
            value: `${availablePct}%`,
            textClass: 'text-emerald-600 dark:text-emerald-400',
          },
        ],
      },
    ];
  }, [kpis]);

  return (
    <section aria-label="Indicadores operativos de licencias por cupos">
      <KpiGrid
        loading={loading}
        items={items}
        columns={4}
        kpiHelpMap={helpData?.kpisHelp || {}}
      />
    </section>
  );
}
