import {
  AdminerApi as BaseAdminerApi,
  SystemApi,
  CoursesApi,
  UsersApi,
  CompetenciesApi,
  LearningPathsApi,
} from './adminer-api.js';
import { SeatLicensesApi } from './api/seat-licenses-api.js';

export const ManagementConsoleApi = Object.assign({}, BaseAdminerApi, SeatLicensesApi);
export const AdminerApi = ManagementConsoleApi;

export {
  SystemApi,
  CoursesApi,
  UsersApi,
  CompetenciesApi,
  LearningPathsApi,
  SeatLicensesApi,
};

export default ManagementConsoleApi;
