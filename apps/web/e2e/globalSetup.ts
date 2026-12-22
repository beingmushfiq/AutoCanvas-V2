import { execFileSync } from 'node:child_process'
import { e2eEnv } from '../playwright.config.ts'

/**
 * Creates the e2e database if needed and resets it with the demo seed before the run.
 * Uses native Laragon / local `mysql` CLI (no Docker required). In CI set E2E_SKIP_CREATE=1
 * and create the database with the service's root user beforehand.
 */
export default function globalSetup(): void {
  const db = e2eEnv.DB_DATABASE
  if (!/^[a-z0-9_]+$/.test(db)) throw new Error('Unexpected e2e database name.')

  if (!process.env.E2E_SKIP_CREATE) {
    const host = process.env.DB_HOST ?? '127.0.0.1'
    const port = process.env.DB_PORT ?? '3306'
    const rootUser = process.env.MYSQL_ROOT_USER ?? 'root'
    const rootPassword = process.env.MYSQL_ROOT_PASSWORD ?? ''
    const appUser = process.env.DB_USERNAME ?? 'autocanvas'
    const appPass = process.env.DB_PASSWORD ?? 'autocanvas_local_only'

    const args = ['-h', host, '-P', port, '-u', rootUser]
    if (rootPassword !== '') {
      args.push(`-p${rootPassword}`)
    }
    const sql = [
      `CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`,
      `CREATE USER IF NOT EXISTS '${appUser}'@'127.0.0.1' IDENTIFIED BY '${appPass}';`,
      `GRANT ALL PRIVILEGES ON \`${db}\`.* TO '${appUser}'@'127.0.0.1';`,
      'FLUSH PRIVILEGES;',
    ].join(' ')
    args.push('-e', sql)

    execFileSync('mysql', args, { stdio: 'inherit' })
  }

  execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], {
    cwd: '../api',
    env: { ...process.env, ...e2eEnv },
    stdio: 'inherit',
  })
}
