import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { ManagementConsoleApi } from '../../services/management-console-api.js';

// --- Seat Licenses ---

export function useCheckSeatLicenseDependencies(options = {}) {
  return useQuery({
    queryKey: ['seat-license-dependencies'],
    queryFn: () => ManagementConsoleApi.checkSeatLicenseDependencies(),
    staleTime: 60 * 1000,
    ...options,
  });
}

export function useSeatLicensesOverview(params = {}, options = {}) {
  return useQuery({
    queryKey: ['seat-licenses', params],
    queryFn: () => ManagementConsoleApi.getSeatLicensesOverview(params),
    staleTime: 30 * 1000,
    ...options,
  });
}

export function useSeatLicenseDetail(licenseid, params = {}, options = {}) {
  const { enabled = true, ...restOptions } = options;
  return useQuery({
    queryKey: ['seat-license-detail', licenseid, params],
    queryFn: () => ManagementConsoleApi.getSeatLicenseDetail(licenseid, params),
    staleTime: 30 * 1000,
    ...restOptions,
    enabled: Boolean(licenseid) && Boolean(enabled),
  });
}

export function useSeatLicenseAction() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload) => ManagementConsoleApi.seatLicenseAction(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['seat-licenses'] });
      queryClient.invalidateQueries({ queryKey: ['seat-license-detail'] });
    },
  });
}

export function useSeatLicenseBind() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload) => ManagementConsoleApi.bindSeatLicense(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['seat-licenses'] });
      queryClient.invalidateQueries({ queryKey: ['seat-license-detail'] });
    },
  });
}

export function useSeatLicenseRevokeSeat() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload) => ManagementConsoleApi.revokeSeatLicenseSeat(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['seat-licenses'] });
      queryClient.invalidateQueries({ queryKey: ['seat-license-detail'] });
    },
  });
}
