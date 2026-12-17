import { execFileSync } from 'node:child_process'
import { e2eEnv } from '../playwright.config.ts'

/**
 * Creates the e2e database if needed and resets it with the demo seed before the run. Locally the
 * database is created through the Docker MySQL container; in CI set E2E_SKIP_CREATE=1 and create it
 * with the service's root user.
 */
export default function globalSetup(): void {
  const db = e2eEnv.DB_DATABASE
  if (!/^[a-z0-9_]+$/.test(db)) throw new Error('Unexpected e2e database name.')
  if (!process.env.E2E_SKIP_CREATE) {
    const container = process.env.MYSQL_CONTAINER ?? 'autocanvas-mysql'
    execFileSync(
      'docker',
      [
        'exec',
        '-e',
        `MYSQL_PWD=${process.env.MYSQL_ROOT_PASSWORD ?? 'root_local_only'}`,
        container,
        'mysql',
        '-uroot',
        '-e',
        `CREATE DATABASE IF NOT EXISTS \`${db}\`; GRANT ALL ON \`${db}\`.* TO '${process.env.DB_USERNAME ?? 'autocanvas'}'@'%';`,
      ],
      { stdio: 'inherit' },
    )
  }
  execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], {
    cwd: '../api',
    env: { ...process.env, ...e2eEnv },
    stdio: 'inherit',
  })
}
