export type HealthStatus = 'ok' | 'error';

export interface HealthChecks {
  readonly database: HealthStatus;
}

export interface HealthReport {
  readonly status: HealthStatus;
  readonly checks: HealthChecks;
  readonly timestamp: string;
}
