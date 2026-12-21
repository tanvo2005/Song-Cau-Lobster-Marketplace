import { readdirSync, readFileSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { cwd } from 'node:process'
import { describe, expect, it } from 'vitest'

const SRC_ROOT = resolve(cwd(), 'src')

function collectJsxFiles(dirPath) {
  const results = []
  for (const entry of readdirSync(dirPath, { withFileTypes: true })) {
    const fullPath = join(dirPath, entry.name)
    if (entry.isDirectory()) {
      if (entry.name === '__tests__') continue
      results.push(...collectJsxFiles(fullPath))
    } else if (entry.isFile() && entry.name.endsWith('.jsx')) {
      results.push(fullPath)
    }
  }
  return results
}

const ALLOWED_FORMATTERS =
  /\b(?:formatQuantityKg|formatQuantityNumber|formatQuantityDiffKg|formatQuantityForInput|formatWeightDiffKg)\s*\(/

/**
 * Tìm các vị trí nội suy trực tiếp trường kết thúc bằng _kg ra JSX hoặc chuỗi có chữ kg
 * mà không đi qua hàm định dạng dùng chung trong frontend/src/lib/quantityFormat.js.
 */
export function findRawQuantityInterpolations(source, fileLabel = '<memory>') {
  const violations = []
  const lines = source.split(/\r?\n/)
  const directJsxPattern = /(?<!\$)\{\s*(?!(?:errors|fieldErrors)\.)[A-Za-z0-9_?.]+\.(?:[a-z_]+_kg)\s*\}/g
  const templateKgPattern = /\$\{\s*(?!(?:errors|fieldErrors)\.)[A-Za-z0-9_?.]+\.(?:[a-z_]+_kg)\s*\}/g

  lines.forEach((line, idx) => {
    if (ALLOWED_FORMATTERS.test(line)) {
      return
    }
    // Bỏ qua các props JSX như value={values.quantity_kg} hay aria-invalid={...}
    if (/\b(?:value|aria-invalid|defaultValue|placeholder)\s*=\s*\{/.test(line)) {
      return
    }
    for (const pattern of [directJsxPattern, templateKgPattern]) {
      pattern.lastIndex = 0
      const match = pattern.exec(line)
      if (match) {
        violations.push(`${fileLabel}:${idx + 1}: ${match[0]}`)
      }
    }
  })

  return violations
}

describe('Quantity display guard contract across all JSX files', () => {
  it('detects raw *_kg interpolations in sample snippets', () => {
    const sample = [
      '<td>{item.quantity_kg} kg</td>',
      '<p>{detail.agreed_quantity_kg} kg</p>',
      'const msg = `Còn ${listing.available_quantity_kg} kg`',
      '<td>{formatQuantityKg(item.quantity_kg)}</td>',
      '<input value={values.requested_quantity_kg} />',
    ].join('\n')

    expect(findRawQuantityInterpolations(sample, 'sample.jsx')).toEqual([
      'sample.jsx:1: {item.quantity_kg}',
      'sample.jsx:2: {detail.agreed_quantity_kg}',
      'sample.jsx:3: ${listing.available_quantity_kg}',
    ])
  })

  it('has ZERO raw *_kg interpolations in any production JSX component or page', () => {
    const files = collectJsxFiles(SRC_ROOT)
    const violations = []
    for (const filePath of files) {
      const relPath = relative(SRC_ROOT, filePath).replaceAll('\\', '/')
      const source = readFileSync(filePath, 'utf8')
      violations.push(...findRawQuantityInterpolations(source, relPath))
    }
    expect(violations).toEqual([])
  })
})
