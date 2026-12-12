# Accessibility & HTML Validation Fixes

## Issues Fixed

### 1. Invalid HTML - Button Wrapper Inside `<p>` Tag ✓
**File**: `src/blocks/events/event-create-form/render.php`

**Issue**: Button wrapper div was nested inside a `<p>` element, which is invalid HTML.

```html
<!-- Before (Invalid) -->
<p>
    <div class="wp-block-button clanbite-button clanbite-button--secondary">
        <button>...</button>
    </div>
</p>
```

**Fix**: Changed wrapper to `<div>` to maintain valid HTML structure.

```html
<!-- After (Valid) -->
<div>
    <div class="wp-block-button clanbite-button clanbite-button--secondary">
        <button>...</button>
    </div>
</div>
```

### 2. Missing Focus Outline (Accessibility Regression) ✓
**File**: `src/blocks/players/user-nav/style.scss`

**Issue**: The new `.clanbite-user-nav__trigger` styles removed the explicit focus outline that was previously set, creating an accessibility regression for keyboard users.

**Fix**: Restored visible focus style consistent with the design system:

```scss
.clanbite-user-nav__trigger {
    // ... existing styles
    
    &:focus {
        outline: 2px solid var(--wp--preset--color--primary, #0073aa);
        outline-offset: 2px;
    }
}
```

### 3. Missing [hidden] Protection ✓
**File**: `src/blocks/players/user-nav/style.scss`

**Issue**: Removed `[hidden] { display: none !important; }` rule could regress dropdown's hidden state under some themes.

**Fix**: Restored scoped [hidden] rule to ensure reliable open/closed behavior across themes:

```scss
.clanbite-user-nav {
    position: relative;
    display: inline-block;

    /* Menus stay closed on first paint; some themes override raw [hidden]. */
    [hidden] {
        display: none !important;
    }
    
    // ... rest of styles
}
```

Also kept the scoped rule on the dropdown:

```scss
.clanbite-user-nav__dropdown {
    // ... existing styles
    
    &[hidden] {
        display: none !important;
    }
}
```

### 4. Missing Text Truncation ✓
**File**: `src/blocks/players/user-nav/style.scss`

**Issue**: With the introduction of shared avatar/cover/button styles, blocks which relied on class-specific truncation might not behave correctly in constrained layouts.

**Fix**: Added text truncation for username and profile name to ensure proper display in constrained layouts:

```scss
.clanbite-user-nav__username {
    font-size: 0.9rem;
    font-weight: 500;
    max-width: 150px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.clanbite-user-nav__profile-name {
    font-weight: 600;
    font-size: 0.95rem;
    max-width: 200px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
```

## Build Status ✓

All fixes have been applied and the core Clanbite plugin has been rebuilt successfully with no errors.

## Files Modified

1. `src/blocks/events/event-create-form/render.php`
2. `src/blocks/players/user-nav/style.scss`

## Testing Recommendations

1. **HTML Validation**: Verify the event create form success screen renders valid HTML
2. **Keyboard Navigation**: Tab through the user nav trigger and verify visible focus outline
3. **Theme Compatibility**: Test dropdown behavior with various WordPress themes
4. **Text Truncation**: Test username/profile name display with long names in narrow viewports
5. **Responsive Layout**: Verify user nav behaves correctly in mobile and desktop layouts
