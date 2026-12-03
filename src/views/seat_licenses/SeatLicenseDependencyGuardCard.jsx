import React from 'react';
import { AlertTriangle, ExternalLink, RotateCw } from 'lucide-react';
import { Card } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';

/**
 * Guard card shown when the required enrol_seatlicense Moodle plugin is missing or disabled.
 *
 * @param {Object} props
 */
export function SeatLicenseDependencyGuardCard({ missing = [], installed = false, onRetry }) {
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
