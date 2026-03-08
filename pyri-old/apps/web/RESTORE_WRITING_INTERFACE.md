# Restoring the Writing Interface

The writing interface was temporarily hidden on 2025-12-20. This document explains how to restore it.

## Quick Summary

All writing interface elements were commented out using HTML/JavaScript comments (`<!-- -->` and `/* */`).
To restore, simply uncomment the marked sections in the files below.

## Files to Modify (5 files)

### 1. `/var/www/html/s3/partials/sidebar-navigation.html`

**Lines 29-37:** Uncomment the Writing menu item

```html
<!-- Writing interface hidden for now -->
<!--
<li class="sidebar-item">
  <a class="sidebar-link" href="/research-creator" data-page="research-creator">
    <i class="ti ti-pencil-plus"></i>
    <span class="hide-menu">Writing</span>
  </a>
</li>
-->
```

**Action:** Remove the comment markers around the `<li>` element

---

### 2. `/var/www/html/s3/home-app-user.html`

This file has multiple changes that need to be reverted:

#### A. HTML Changes

**Lines 73, 187:** Change layout back to 3 cards
- Change: `<div class="row main-cards-row g-4 justify-content-center">`
- To: `<div class="row main-cards-row g-4">`
- Remove `justify-content-center`

**Lines 75, 111, 190, 209:** Change card width back to 3-column layout
- Change: `<div class="col-12 col-md-6 col-lg-5">`
- To: `<div class="col-12 col-md-4">`

**Lines 146-180:** Uncomment the writeCarousel in main section

```html
<!-- Writing interface hidden for now -->
<!--
<div class="col-12 col-md-4">
  <div class="card h-100 d-flex flex-column p-1 p-sm-3 p-md-1 p-lg-3">
    ...entire writeCarousel card...
  </div>
</div>
-->
```

**Lines 228-247:** Uncomment the write card in alternative section

```html
<!-- Writing interface hidden for now -->
<!--
<div class="col-12 col-md-4">
  <a href="./research-creator" class="text-decoration-none">
    ...entire write card...
  </a>
</div>
-->
```

#### B. JavaScript Changes

**Line 281:** Uncomment writingProjectsData variable
- Change: `// let writingProjectsData = [];`
- To: `let writingProjectsData = [];`

**Lines 448-537:** Uncomment loadWritingContent() function
```javascript
// Writing interface hidden - function commented out
/*
async function loadWritingContent() {
  ...entire function...
}
*/
```

**Lines 562-582:** Uncomment writing helper functions
```javascript
// Writing interface hidden - functions commented out
/*
function getCurrentlyActiveProjectId() { ... }
function updateWritingButtonText() { ... }
*/
```

**Lines 621-648:** Uncomment writing button click handler
```javascript
// Writing interface hidden - button click handler commented out
/*
// Add click handler for Continue writing button
document.getElementById('continue-writing-btn').addEventListener('click', ...);
*/
```

**Lines 656-677:** Uncomment writeCarousel event listeners
```javascript
// Writing interface hidden - carousel event listeners commented out
/*
const writingCarousel = document.getElementById('writeCarousel');
if (writingCarousel) { ... }
*/
```

**Lines 683-685:** Restore loadWritingContent() to Promise.all
- Change:
  ```javascript
  await Promise.all([
    loadReadingContent(),
    loadKnowledgeGraphContent()
    // loadWritingContent() - commented out
  ]);
  ```
- To:
  ```javascript
  await Promise.all([
    loadReadingContent(),
    loadKnowledgeGraphContent(),
    loadWritingContent()
  ]);
  ```

**Line 693:** Restore 'writeCarousel' to carousels array
- Change: `const carousels = ['readingCarousel', 'graphCarousel'];`
- To: `const carousels = ['readingCarousel', 'graphCarousel', 'writeCarousel'];`

---

### 3. `/var/www/html/s3/home-new-user.html`

**Lines 81:** Remove `justify-content-center` from row
- Change: `<div class="row main-cards-row g-4 justify-content-center">`
- To: `<div class="row main-cards-row g-4">`

**Lines 82, 96:** Change card widths back to 3-column layout
- Change: `<div class="col-12 col-md-6 col-lg-5">`
- To: `<div class="col-12 col-md-4">`

**Lines 110-125:** Uncomment the Write feature card

```html
<!-- Writing interface hidden for now -->
<!--
<div class="col-12 col-md-4">
  <div class="card h-100 d-flex flex-column feature-card p-3" data-track="card-write">
    ...entire write card...
  </div>
</div>
-->
```

---

### 4. `/var/www/html/s3/static-model/home-app-user.html`

**Lines 78-101:** Uncomment Write submenu in sidebar

```html
<!-- Writing interface hidden for now -->
<!--
<li class="sidebar-item">
  <a class="sidebar-link" href="#" data-submenu="write-submenu">
    ...entire submenu...
  </a>
</li>
-->
```

**Lines 316-382:** Uncomment writeCarousel in main section

**Lines 439-459:** Uncomment Write card in alternative section

**Note:** Also adjust card widths from `col-md-6` back to `col-md-4` throughout the file.

---

### 5. `/var/www/html/s3/static-model/home-new-user.html`

**Line 188:** Remove `justify-content-center` from row
- Change: `<div class="row main-cards-row g-4 justify-content-center">`
- To: `<div class="row main-cards-row g-4">`

**Lines 189, 203:** Change card widths back to 3-column layout
- Change: `<div class="col-12 col-md-6 col-lg-5">`
- To: `<div class="col-12 col-md-4">`

**Lines 217-232:** Uncomment the Write feature card

---

## Search Markers

To quickly find all commented sections, search for these markers:

- `Writing interface hidden` - Marks all commented-out sections
- `write-loader` - The write carousel loader element
- `continue-writing-btn` - The write button
- `writeCarousel` - The write carousel element
- `research-creator` - Links to the writing workspace

## Verification Checklist

After uncommenting:

- [ ] Writing menu appears in sidebar navigation
- [ ] Home pages show 3 cards (Reading, Knowledge Graph, Write)
- [ ] Write carousel loads on home-app-user
- [ ] Continue writing button works
- [ ] No JavaScript errors in browser console
- [ ] Layout uses `col-md-4` for 3-column grid

## Quick Test

After restoration, test by:

```bash
curl http://localhost/home-app-user | grep -c "writeCarousel"
# Should return > 0 if uncommented correctly
```

---

**Last hidden:** 2025-12-20
**Reason:** Temporarily removing writing interface from public view
**Expected restoration:** TBD
