import { readdirSync, readFileSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { cwd } from 'node:process'
import { describe, expect, it } from 'vitest'

const SRC_ROOT = resolve(cwd(), 'src')
const INDEX_CSS_PATH = resolve(SRC_ROOT, 'index.css')

function collectCssFiles(dirPath) {
  const results = []
  for (const entry of readdirSync(dirPath, { withFileTypes: true })) {
    const fullPath = join(dirPath, entry.name)
    if (entry.isDirectory()) {
      results.push(...collectCssFiles(fullPath))
    } else if (entry.isFile() && entry.name.endsWith('.css')) {
      results.push(fullPath)
    }
  }
  return results
}

function stripCssComments(css) {
  return css.replace(/\/\*[\s\S]*?\*\//g, '')
}

function parseCssBlocks(css) {
  const cleaned = stripCssComments(css)
  const blocks = []
  const regex = /([^{}@][^{}]*)\{([^{}]+)\}/g
  let match
  while ((match = regex.exec(cleaned)) !== null) {
    blocks.push({
      selector: match[1].replace(/\s+/g, ' ').trim(),
      body: match[2].replace(/\s+/g, ' ').trim(),
    })
  }
  return blocks
}

describe('Global form input focus ring CSS contract', () => {
  const indexCss = readFileSync(INDEX_CSS_PATH, 'utf8')
  const indexBlocks = parseCssBlocks(indexCss)

  it('defines all approved focus ring design tokens in index.css', () => {
    const requiredTokens = [
      '--focus-ring-color',
      '--focus-ring-halo',
      '--focus-ring-error-color',
      '--focus-ring-error-halo',
      '--focus-ring-inner-width',
      '--focus-ring-width',
      '--focus-ring-offset',
    ]

    for (const token of requiredTokens) {
      expect(indexCss).toContain(`${token}:`)
    }
  })

  it('keeps links, buttons, and summary on the existing outline focus-visible rule without inputs', () => {
    const interactiveBlock = indexBlocks.find(
      (b) =>
        b.selector.includes('a:focus-visible') &&
        b.selector.includes('button:focus-visible') &&
        b.selector.includes('summary:focus-visible'),
    )

    expect(interactiveBlock).toBeDefined()
    expect(interactiveBlock.body).toContain('outline: 3px solid var(--color-link)')
    expect(interactiveBlock.selector).not.toMatch(/\b(input|select|textarea):focus-visible\b/)
  })

  it('defines a single global focus rule for input, textarea, and select with transparent outline, border-color, box-shadow, error state, and reduced-motion', () => {
    const focusBlock = indexBlocks.find(
      (b) =>
        b.selector.includes('textarea:focus:not(:disabled)') &&
        b.selector.includes('select:focus:not(:disabled)') &&
        b.selector.includes(':focus:not(:disabled)') &&
        !b.selector.includes('aria-invalid'),
    )

    expect(focusBlock).toBeDefined()
    expect(focusBlock.body).toContain('outline: 2px solid transparent')
    expect(focusBlock.body).toContain('border-color: var(--focus-ring-color)')
    expect(focusBlock.body).toContain('box-shadow:')
    expect(focusBlock.body).toContain('var(--focus-ring-halo)')
    expect(focusBlock.body).not.toContain('!important')

    const errorFocusBlock = indexBlocks.find(
      (b) =>
        b.selector.includes("textarea[aria-invalid='true']:focus:not(:disabled)") &&
        b.selector.includes("select[aria-invalid='true']:focus:not(:disabled)"),
    )

    expect(errorFocusBlock).toBeDefined()
    expect(errorFocusBlock.body).toContain('border-color: var(--focus-ring-error-color)')
    expect(errorFocusBlock.body).toContain('var(--focus-ring-error-halo)')
    expect(errorFocusBlock.body).not.toContain('!important')

    expect(indexCss).toMatch(/@media\s*\(prefers-reduced-motion:\s*reduce\)[\s\S]*transition:\s*none/)
  })

  it('forbids bare outline: none / outline: 0 and !important on any input, textarea, or select focus selector across all CSS files', () => {
    const cssFiles = collectCssFiles(SRC_ROOT)
    const violations = []

    for (const filePath of cssFiles) {
      const relPath = relative(SRC_ROOT, filePath).replaceAll('\\', '/')
      const blocks = parseCssBlocks(readFileSync(filePath, 'utf8'))

      for (const block of blocks) {
        const targetsInputControl =
          /\b(input|textarea|select)\b|\.farm-input|\.discovery-control|\.discovery-search-field__input|\.auth-role-card__input/.test(
            block.selector,
          )
        const isFocusRule = /:focus/.test(block.selector)

        if (!targetsInputControl || !isFocusRule) {
          continue
        }

        if (/outline\s*:\s*(none|0)\b/i.test(block.body)) {
          violations.push(`${relPath} [${block.selector}] uses bare outline: none/0`)
        }
        if (/!important/i.test(block.body)) {
          violations.push(`${relPath} [${block.selector}] uses !important`)
        }
      }
    }

    expect(violations).toEqual([])
  })
})
