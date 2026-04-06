import ColumnToggler from './components/ColumnToggler.vue'
import { registerMixin, generateCacheKey, encode, toList, decode } from './components/ColumnToggler'
import { createVNode, render } from 'vue'

try {

    registerMixin(Nova.pages[ 'Nova.Lens' ].components[ 'ResourceLens' ])

} catch {

    console.error('ColumnToggler: Unable to register mixin for Lens view')

}

Nova.booting(app => {

    const componentFn = app.component

    app.component = function (name, component) {

        if (name === 'ResourceIndex') {
            registerMixin(component)
        }

        return componentFn.call(this, name, component)

    }

    app.mixin({
        mounted() {

            if (this._.type?.__file?.endsWith('ResourceTableToolbar.vue')) {

                const currentResourceName = this.isLensView ? this.lens : this.resourceName
                const cacheKey = generateCacheKey(currentResourceName)

                const observer = new MutationObserver(() => {
                    const input = document.querySelector('input[name="columnToggler"]')
                    if (!input) return

                    const raw = localStorage.getItem(cacheKey)
                    if (raw) {
                        const state = decode(raw)
                        const encoded = Array.isArray(state) ? encode(toList(state)) : String(state)
                        input.value = encoded
                        input.dispatchEvent(new Event('input', { bubbles: true }))
                    }

                    observer.disconnect()
                })

                observer.observe(document.body, { childList: true, subtree: true })

                this.$once?.('hook:beforeUnmount', () => observer.disconnect())

                const container = document.createElement('div')
                container.classList.add('column-toggler')

                const relationship = this.actionQueryString?.viaRelationship
                const resourceName = this.isLensView ? this.lens : this.resourceName

                let target

                if (relationship) {
                    target = `[dusk="${ resourceName }-index-component"][data-relationship="${ relationship }"] div.h-9.ml-auto.flex.items-center.pr-2.md\\:pr-3 > div.hidden.md\\:flex.px-2`
                } else if (this.isLensView) {
                    target = `[dusk="${ resourceName }-lens-component"] div.h-9.ml-auto.flex.items-center.pr-2.md\\:pr-3 > div.hidden.md\\:flex.px-2`
                } else {
                    target = `[dusk="${ resourceName }-index-component"] div.h-9.ml-auto.flex.items-center.pr-2.md\\:pr-3 > div.hidden.md\\:flex.px-2`
                }

                const element = this._.vnode.el.querySelector(target)

                if (element) {

                    element.insertAdjacentElement('afterend', container)

                    const vnode = createVNode(ColumnToggler, { tableToolbar: this })
                    vnode.appContext = app._context

                    render(vnode, container)

                }

            }

        },
    })

})
