import { MoodleApi } from '../moodle-api.js';

export const SeatLicensesApi = {
  /**
   * Check whether enrol_seatlicense is installed and enabled.
   *
   * @returns {Promise<{installed: boolean, enabled: boolean, missing: string[]}>}
   */
  async checkSeatLicenseDependencies() {
    return await MoodleApi.call('tool_management_console_check_seatlicense_dependencies');
  },

  /**
   * Fetch global seat license KPIs and paginated inventory.
   *
   * @param {Object} [params]
   * @param {number} [params.page=0]
   * @param {number} [params.perpage=20]
   * @param {string} [params.search='']
   * @param {number} [params.status=-1]
   * @param {number} [params.licensetype=-1]
   * @param {number} [params.courseid=0]
   * @param {number} [params.cohortid=0]
   * @returns {Promise<{kpis: Object, items: Array, total: number}>}
   */
  async getSeatLicensesOverview({
    page = 0,
    perpage = 20,
    search = '',
    status = -1,
    licensetype = -1,
    courseid = 0,
    cohortid = 0,
  } = {}) {
    return await MoodleApi.call('tool_management_console_get_seatlicenses_overview', {
      page,
      perpage,
      search,
      status,
      licensetype,
      courseid,
      cohortid,
    });
  },

  /**
   * Fetch detailed seat license info, linked entities, and paginated seat holders.
   *
   * @param {number} licenseid
   * @param {Object} [params]
   * @param {number} [params.page=0]
   * @param {number} [params.perpage=20]
   * @param {string} [params.seatstate='']
   * @param {number} [params.courseid=0]
   * @param {number} [params.cohortid=0]
   * @param {string} [params.allocsource='']
   * @param {string} [params.search='']
   * @returns {Promise<{license: Object, courses: Array, users: Array, cohorts: Array, seats: Array, total: number}>}
   */
  async getSeatLicenseDetail(
    licenseid,
    {
      page = 0,
      perpage = 20,
      seatstate = '',
      courseid = 0,
      cohortid = 0,
      allocsource = '',
      search = '',
    } = {}
  ) {
    return await MoodleApi.call('tool_management_console_get_seatlicense_detail', {
      licenseid,
      page,
      perpage,
      seatstate,
      courseid,
      cohortid,
      allocsource,
      search,
    });
  },

  /**
   * Create, update, or delete a seat license.
   *
   * @param {Object} payload
   * @param {'create'|'update'|'delete'} payload.action
   * @param {number} [payload.licenseid=0]
   * @param {string|null} [payload.name=null]
   * @param {string|null} [payload.reference=null]
   * @param {number} [payload.licensetype=-1]
   * @param {number} [payload.allocations=-1]
   * @param {number} [payload.validfrom=-1]
   * @param {number} [payload.expiresafter=-1]
   * @param {number} [payload.validlengthdays=-1]
   * @param {number} [payload.cutoffdate=-1]
   * @param {number} [payload.status=-1]
   * @param {number[]} [payload.courseids=[]]
   * @returns {Promise<{success: boolean, licenseid: number, message: string}>}
   */
  async seatLicenseAction({
    action,
    licenseid = 0,
    name = null,
    reference = null,
    licensetype = -1,
    allocations = -1,
    validfrom = -1,
    expiresafter = -1,
    validlengthdays = -1,
    cutoffdate = -1,
    status = -1,
    courseids = [],
  } = {}) {
    return await MoodleApi.call('tool_management_console_seatlicense_action', {
      action,
      licenseid,
      name,
      reference,
      licensetype,
      allocations,
      validfrom,
      expiresafter,
      validlengthdays,
      cutoffdate,
      status,
      courseids,
    });
  },

  /**
   * Bind or unbind courses, direct users, or cohorts on a seat license.
   *
   * @param {Object} params
   * @param {'bind'|'unbind'} params.action
   * @param {'courses'|'users'|'cohorts'} params.target
   * @param {number} params.licenseid
   * @param {number[]} [params.targetids=[]]
   * @returns {Promise<{success: boolean, affectedusers: number, affectedallocations: number, availableseats: number, message: string}>}
   */
  async bindSeatLicense({ action, target, licenseid, targetids = [] } = {}) {
    return await MoodleApi.call('tool_management_console_seatlicense_bind', {
      action,
      target,
      licenseid,
      targetids,
    });
  },

  /**
   * Revoke a single course allocation or a user's full seat on a license.
   *
   * @param {Object} params
   * @param {number} params.licenseid
   * @param {number} params.userid
   * @param {number} [params.courseid=0]
   * @returns {Promise<{success: boolean, releasedseat: boolean, message: string}>}
   */
  async revokeSeatLicenseSeat({ licenseid, userid, courseid = 0 } = {}) {
    return await MoodleApi.call('tool_management_console_seatlicense_revoke_seat', {
      licenseid,
      userid,
      courseid,
    });
  },
};

export default SeatLicensesApi;
