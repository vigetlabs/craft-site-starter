import { afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import Alpine from 'alpinejs'
import focus from '@alpinejs/focus'
import nav from './nav'

/**
 * The parts of templates/_partials/nav-desktop.twig that the component
 * drives: toggles that control a submenu each, at level 1.
 *
 * jsdom doesn't lay out or show the page, so two things the nav does in a
 * browser can't be tested here: closing on a click outside (Alpine's
 * `.outside` modifier skips elements with no size), and focusing a submenu's
 * first link (jsdom won't focus it before x-show has revealed the submenu).
 */
const NAV = `
  <nav x-data="nav" @keyup.escape.window="popStack(1)">
    <ul @click.outside="resetStack()">
      ${['About', 'Work']
        .map(
          (title) => `
            <li x-data x-id="['subnav']">
              <button
                :aria-expanded="isInStack($refs.subnav)"
                :aria-controls="$id('subnav')"
                @click="toggle($refs.subnav)"
              >${title}</button>
              <ul :id="$id('subnav')" x-ref="subnav" x-show="isInStack($refs.subnav)" data-level="1">
                <li><a href="/${title.toLowerCase()}/one">${title} one</a></li>
              </ul>
            </li>
          `,
        )
        .join('')}
    </ul>
  </nav>
`

const toggle = (name) =>
  [...document.querySelectorAll('nav button')].find(
    (button) => button.textContent === name,
  )
const submenu = (name) =>
  document.getElementById(toggle(name).getAttribute('aria-controls'))
const isOpen = (name) =>
  toggle(name).getAttribute('aria-expanded') === 'true' &&
  submenu(name).style.display !== 'none'

/**
 * Waits for the page to catch up: x-show changes `display` on the next
 * animation frame, and the focus plugin moves focus in a timeout.
 */
const settle = () =>
  new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve)))

const click = async (element) => {
  element.click()
  await settle()
}

describe('nav', () => {
  beforeAll(() => {
    Alpine.plugin(focus)
    Alpine.data('nav', nav)
    Alpine.start()
  })

  beforeEach(async () => {
    document.body.innerHTML = NAV
    // Alpine starts components added to the page
    await settle()
  })

  afterEach(() => {
    Alpine.destroyTree(document.body)
    document.body.innerHTML = ''
  })

  it('starts with every submenu closed', () => {
    expect(isOpen('About')).toBe(false)
    expect(isOpen('Work')).toBe(false)
  })

  it('opens a submenu', async () => {
    await click(toggle('About'))

    expect(isOpen('About')).toBe(true)
    expect(isOpen('Work')).toBe(false)
  })

  it('closes the open submenu when another one opens', async () => {
    await click(toggle('About'))
    await click(toggle('Work'))

    expect(isOpen('About')).toBe(false)
    expect(isOpen('Work')).toBe(true)
  })

  it('closes a submenu when its toggle is clicked again', async () => {
    await click(toggle('About'))
    expect(isOpen('About')).toBe(true)

    await click(toggle('About'))

    expect(isOpen('About')).toBe(false)
  })

  it('closes the submenu on Escape and returns focus to its toggle', async () => {
    await click(toggle('About'))
    expect(isOpen('About')).toBe(true)

    window.dispatchEvent(new KeyboardEvent('keyup', { key: 'Escape' }))
    await settle()

    expect(isOpen('About')).toBe(false)
    expect(document.activeElement).toBe(toggle('About'))
  })
})
