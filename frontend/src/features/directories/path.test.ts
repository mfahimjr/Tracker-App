import { describe, expect, it } from 'vitest'
import type { FolderDto } from '../../api/directories'
import { ancestry, childrenOf, parseFolderParam, roots, subtreeIds } from './path'
import { fileSize, previewKind } from './files'

const folder = (id: number, parent_id: number | null, name: string): FolderDto => ({
  id, parent_id, name, managers_only: false, folder_count: 0, document_count: 0, total_document_count: 0,
  can: { create: false, manage: false },
})

// Operations > Templates > Letters, plus Engineering. Folder 9's parent (8) is hidden from this user.
const tree = [folder(1, null, 'Operations'), folder(2, 1, 'Templates'), folder(3, 2, 'Letters'), folder(4, null, 'engineering'), folder(9, 8, 'Shared')]

describe('directory path helpers', () => {
  it('lists children sorted by name ignoring case', () => {
    expect(childrenOf(tree, null).map((f) => f.name)).toEqual(['engineering', 'Operations'])
    expect(childrenOf(tree, 1).map((f) => f.id)).toEqual([2])
  })

  it('builds the breadcrumb from the top down', () => {
    expect(ancestry(tree, 3).map((f) => f.name)).toEqual(['Operations', 'Templates', 'Letters'])
    expect(ancestry(tree, null)).toEqual([])
  })

  it('starts the breadcrumb at a folder whose parent is hidden', () => {
    expect(ancestry(tree, 9).map((f) => f.id)).toEqual([9])
    expect(roots(tree).map((f) => f.id)).toEqual([4, 1, 9])
  })

  it('accepts only visible folder ids from the URL', () => {
    expect(parseFolderParam('2', tree)).toBe(2)
    expect(parseFolderParam('8', tree)).toBeNull()
    expect(parseFolderParam('2abc', tree)).toBeNull()
    expect(parseFolderParam(null, tree)).toBeNull()
  })

  it('collects a folder and everything below it', () => {
    expect([...subtreeIds(tree, 1)].sort()).toEqual([1, 2, 3])
  })
})

describe('file helpers', () => {
  it('previews only safe types', () => {
    expect(previewKind('image/png')).toBe('image')
    expect(previewKind('application/pdf')).toBe('pdf')
    expect(previewKind('text/csv')).toBe('text')
    expect(previewKind('image/svg+xml')).toBe('none')
    expect(previewKind('text/html')).toBe('none')
    expect(previewKind(null)).toBe('none')
  })

  it('formats sizes', () => {
    expect(fileSize(512)).toBe('512 B')
    expect(fileSize(2048)).toBe('2.0 KB')
    expect(fileSize(5 * 1024 * 1024)).toBe('5.0 MB')
    expect(fileSize(null)).toBe('-')
  })
})
