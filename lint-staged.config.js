import path from 'node:path'
import process from 'node:process'

/**
 * PHPStan analyses the `paths` in phpstan.neon. Files passed on the command
 * line are analysed even when they're outside those paths, and tests/ needs
 * Codeception's generated classes, which PHPStan doesn't load. So PHPStan only
 * gets the staged files under these paths.
 */
const PHPSTAN_PATHS = ['modules', 'config']

/**
 * Match a file, or anything inside a directory, from a list of paths.
 */
const within = (paths) => (file) =>
  paths.some((p) => file === p || file.startsWith(`${p}${path.sep}`))

/**
 * Function tasks return a command string that lint-staged splits on spaces,
 * not a shell. Quote each path so one with a space stays a single argument.
 */
const quote = (file) => `"${file}"`

/**
 * This runs within the DDEV container
 * We have access to the appropriate PHP & Composer versions
 */
export default {
  // One entry, so PHPStan runs after ECS has finished fixing the files
  '**/*.php': (files) => {
    const staged = files.map((file) => path.relative(process.cwd(), file))
    const analysed = staged.filter(within(PHPSTAN_PATHS))

    return [
      `./vendor/bin/ecs check --ansi --fix ${staged.map(quote).join(' ')}`,
      ...(analysed.length > 0
        ? [
            `./vendor/bin/phpstan analyse --memory-limit=1G ${analysed.map(quote).join(' ')}`,
          ]
        : []),
    ]
  },
  '*.{js,jsx,ts,tsx}': ['eslint --fix', 'prettier --ignore-unknown --write'],
  // Negate the JS files above so there isn't a race condition
  // This runs prettier on every type of file other than the extensions listed below
  // https://github.com/lint-staged/lint-staged?tab=readme-ov-file#task-concurrency
  '!(*.js|*.jsx|*.ts|*.tsx)': 'prettier --ignore-unknown --write',
}
