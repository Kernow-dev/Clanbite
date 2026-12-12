# Unified CSS Architecture - CORRECTED

## Separation of Concerns ✅

### Core Clanbite (`/clanbite/src/blocks/shared/styles/`)
**Contains ONLY:**
- Base component structures (buttons, modals, forms, lists, nav, cards)
- WordPress integration classes (wp-element-button, wp-block-button)
- Core Clanbite base classes (clanbite-button, clanbite-modal, etc.)
- Core-specific variants (--challenge, --manage for teams/players)

**Does NOT contain:**
- ❌ Plugin-specific modifiers (--forums, --social-kit, --points, --ranks)
- ❌ Plugin-specific action modifiers (--react, --follow, --post)
- ❌ Plugin-specific component types (--topics, --replies, --post-card)

### Each Plugin's SCSS
**Contains:**
- ✅ Plugin-specific modifiers (e.g., `.clanbite-button--forums`)
- ✅ Plugin-specific action variants (e.g., `.clanbite-button--react` in Forums)
- ✅ Plugin-specific component types (e.g., `.clanbite-list--topics` in Forums)
- ✅ Backward-compatibility aliases for old class names
- ✅ Plugin-specific customizations

## Example: Forums Plugin

**In `/clanbite-forums/src/blocks/forums-shared/_backward-compat.scss`:**
```scss
// Forums-specific variants
.clanbite-button--forums { }
.clanbite-button--react { }
.clanbite-button--follow { }
.clanbite-button--post { }

.clanbite-modal--forums { }
.clanbite-modal--report { }

.clanbite-list--forums { }
.clanbite-list--topics { }
.clanbite-list--replies { }

// Backward compatibility aliases
.clanbite-forums-board__btn {
    // Maps to unified button
}
```

## HTML Usage

Forums buttons use:
```html
<button class="wp-element-button clanbite-button clanbite-button--primary clanbite-button--follow clanbite-button--forums">
```

Where:
- `wp-element-button` = WordPress (for theme.json)
- `clanbite-button` = Core Clanbite base class
- `clanbite-button--primary` = Core Clanbite variant
- `clanbite-button--follow` = Forums-specific action (defined in Forums SCSS)
- `clanbite-button--forums` = Forums plugin modifier (defined in Forums SCSS)

## Benefits

1. **Clean separation** - Core doesn't know about plugins
2. **Plugin independence** - Each plugin defines its own variants
3. **No bloat** - Core doesn't ship CSS for plugins that aren't installed
4. **Maintainability** - Each plugin manages its own styles
5. **Extensibility** - Third-party plugins can follow same pattern

## Files Corrected

- ✅ `/clanbite/src/blocks/shared/styles/_buttons.scss` - Removed plugin modifiers
- ✅ `/clanbite/src/blocks/shared/styles/_modals.scss` - Removed plugin modifiers
- ✅ `/clanbite/src/blocks/shared/styles/_forms.scss` - Removed plugin modifiers
- ✅ `/clanbite/src/blocks/shared/styles/_lists.scss` - Removed plugin modifiers
- ✅ `/clanbite/src/blocks/shared/styles/_navigation.scss` - Removed plugin modifiers
- ✅ `/clanbite/src/blocks/shared/styles/_cards.scss` - Removed plugin modifiers
- ✅ `/clanbite-forums/src/blocks/forums-shared/_backward-compat.scss` - Added Forums-specific variants

## Architecture Now Correct ✅

Core provides the foundation. Each plugin extends it with its own variants.
