import { readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, relative, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const __dirname = dirname(fileURLToPath(import.meta.url))
const FEATURES_DIR = resolve(__dirname, '../../features')

/**
 * Thu thập mọi file .js/.jsx nằm trong frontend/src/features/<feature>/api/ (loại trừ __tests__).
 * @param {string} rootDir
 * @returns {string[]}
 */
function listFeatureApiFiles(rootDir) {
  const files = []
  for (const featureName of readdirSync(rootDir)) {
    const apiDir = join(rootDir, featureName, 'api')
    try {
      if (!statSync(apiDir).isDirectory()) continue
    } catch {
      continue
    }
    for (const entry of readdirSync(apiDir)) {
      const fullPath = join(apiDir, entry)
      if (statSync(fullPath).isFile() && /\.(js|jsx)$/.test(entry)) {
        files.push(fullPath)
      }
    }
  }
  return files.sort()
}

/**
 * Bỏ comment dòng và comment khối (kể cả JSDoc) để chỉ kiểm tra code thực thi.
 * @param {string} source
 * @returns {string}
 */
function stripComments(source) {
  return source
    .replace(/\/\*[\s\S]*?\*\//g, (match) => match.replace(/[^\n]/g, ' '))
    .replace(/\/\/[^\n]*/g, '')
}

/**
 * Phát hiện chuỗi đường dẫn sai trong module API:
 * - Nháy đơn ('...'), nháy kép ("..."), template literal (`...`)
 * - Biến/hằng nối chuỗi bắt đầu bằng /api/ hoặc chứa api/v1 (VD: const P = '/api/v1'; `${P}/admin`)
 * @param {string} source
 * @returns {Array<{ line: number, snippet: string }>}
 */
export function findApiPrefixViolations(source) {
  const cleaned = stripComments(source)
  const violations = []
  const stringLiteralRegex = /(['"`])((?:\\.|(?!\1)[\s\S])*)\1/g

  let match
  while ((match = stringLiteralRegex.exec(cleaned)) !== null) {
    const content = match[2]
    const hasLeadingApi = /^\s*\/?api\//i.test(content)
    const hasApiV1 = /(?:^|\/)api\/v1(?:\/|$|\?)/i.test(content)

    if (hasLeadingApi || hasApiV1) {
      const line = cleaned.slice(0, match.index).split('\n').length
      violations.push({
        line,
        snippet: match[0],
      })
    }
  }

  // Bắt cả trường hợp nối biến tạo ra "/api/v1" như '/api' + '/v1/...'
  const concatRegex = /(['"`])\/?api\1\s*\+\s*(['"`])\/v1/gi
  while ((match = concatRegex.exec(cleaned)) !== null) {
    const line = cleaned.slice(0, match.index).split('\n').length
    violations.push({
      line,
      snippet: match[0],
    })
  }

  return violations
}

describe('Global API modules path contract (no /api/ or api/v1 prefix)', () => {
  it('detects forbidden /api/v1 prefixes across single quotes, double quotes, template literals, and concatenated variables', () => {
    const sampleBadCode = [
      "const a = '/api/v1/admin/users'",
      'const b = "/api/v1/orders"',
      'const c = `/api/v1/notifications/${id}/read`',
      "const prefix = '/api/v1'",
      'const d = `${prefix}/purchase-requests`',
      "const e = '/api' + '/v1/stats'",
      '// comment /api/v1/ignored should not trigger',
      "const ok = '/admin/users'",
    ].join('\n')

    const found = findApiPrefixViolations(sampleBadCode)
    expect(found.length).toBe(5)
  })

  it('ensures no module in frontend/src/features/*/api/ contains /api/ or api/v1 in executable paths', () => {
    const apiFiles = listFeatureApiFiles(FEATURES_DIR)
    expect(apiFiles.length).toBeGreaterThanOrEqual(11)

    const allViolations = []
    for (const filePath of apiFiles) {
      const source = readFileSync(filePath, 'utf8')
      const violations = findApiPrefixViolations(source)
      for (const v of violations) {
        allViolations.push(`${relative(FEATURES_DIR, filePath)}:${v.line} -> ${v.snippet}`)
      }
    }

    expect(allViolations).toEqual([])
  })
})
