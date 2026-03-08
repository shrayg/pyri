# Asset Management Guidelines

## Overview

All external libraries and dependencies should be hosted locally within the `/s3/assets/` directory to ensure reliability and avoid dependency on external CDNs that may become unavailable.

## Directory Structure

```
/s3/assets/
├── css/
│   ├── bootstrap/
│   │   └── bootstrap.min.css
│   ├── bootstrap-icons/
│   │   └── bootstrap-icons.css
│   ├── summernote/
│   │   └── summernote-bs5.min.css
│   ├── tabler-icons/
│   │   └── tabler-icons.min.css
│   └── [other-library]/
├── js/
│   ├── bootstrap/
│   │   └── bootstrap.bundle.min.js
│   ├── summernote/
│   │   └── summernote-bs5.min.js
│   ├── jquery-3.6.0.min.js
│   └── [other-library]/
└── fonts/
    └── [font-files]
```

## Rules and Best Practices

### 1. Local First Policy
- **ALWAYS** check `/s3/assets/` first for existing libraries before adding CDN links
- **NEVER** use CDN links unless the library is unavailable locally
- **ALWAYS** download and host libraries locally for production use

### 2. Adding New Libraries
When adding a new library:

1. **Check for existing library**: Search `/s3/assets/` for the library
2. **Create directory structure**: 
   ```bash
   mkdir -p /var/www/html/s3/assets/js/[library-name]
   mkdir -p /var/www/html/s3/assets/css/[library-name]
   ```
3. **Download latest stable version**:
   ```bash
   curl -L -o /var/www/html/s3/assets/js/[library]/[library].min.js [CDN_URL]
   curl -L -o /var/www/html/s3/assets/css/[library]/[library].min.css [CDN_URL]
   ```
4. **Update references**: Change all CDN links to local asset paths
5. **Test functionality**: Verify the library works correctly from local assets

### 3. Asset Path Format
- **CSS**: `assets/css/[library-name]/[filename].css`
- **JS**: `assets/js/[library-name]/[filename].js`
- **Fonts**: `assets/fonts/[library-name]/[filename]`

### 4. Version Management
- Include version information in directory names when necessary: `library-name-v1.2.3/`
- Keep a record of library versions in comments or documentation
- Update libraries systematically across the project

### 5. Current Local Assets

#### CSS Libraries
- **Bootstrap 5.3.0**: `assets/css/bootstrap/bootstrap.min.css`
- **Bootstrap Icons 1.11.3**: `assets/css/bootstrap-icons/bootstrap-icons.css`
- **Summernote 0.8.20**: `assets/css/summernote/summernote-bs5.min.css`

#### JavaScript Libraries
- **jQuery 3.6.0**: `assets/js/jquery-3.6.0.min.js`
- **Bootstrap 5.3.0**: `assets/js/bootstrap/bootstrap.bundle.min.js`
- **Summernote 0.8.20**: `assets/js/summernote/summernote-bs5.min.js`

### 6. CDN Fallback Strategy
For critical libraries, implement fallback:
```html
<!-- Try local first -->
<script src="assets/js/jquery-3.6.0.min.js"></script>
<!-- Fallback to CDN if local fails -->
<script>
if (!window.jQuery) {
    document.write('<script src="https://code.jquery.com/jquery-3.6.0.min.js"><\/script>');
}
</script>
```

### 7. Asset Optimization
- Use minified versions for production
- Consider concatenating multiple small libraries into single files
- Implement cache busting for updated assets
- Compress assets with gzip when possible

### 8. Security Considerations
- **Verify integrity**: Check file hashes when downloading from CDNs
- **Regular updates**: Keep libraries updated for security patches
- **Source verification**: Only download from official sources
- **Scan for vulnerabilities**: Use tools to check for known vulnerabilities

### 9. Maintenance Tasks
- **Monthly review**: Check for library updates
- **Quarterly audit**: Remove unused libraries
- **Annual cleanup**: Reorganize and optimize asset structure
- **Dependency tracking**: Maintain list of all external dependencies

### 10. Emergency Procedures
If external CDN is unavailable:
1. **Immediate**: Switch to local assets
2. **Short-term**: Download missing libraries to local assets
3. **Long-term**: Implement monitoring for external dependencies

## Implementation Checklist
- [ ] All libraries moved from CDN to local assets
- [ ] Directory structure follows guidelines
- [ ] All references updated to local paths
- [ ] Functionality tested with local assets
- [ ] Fallback strategies implemented where needed
- [ ] Documentation updated with library versions
- [ ] Asset integrity verified

## Related Files
- `/s3/writing-workspace.html` - Updated to use local assets
- `/.htaccess` - Asset rewrite rules
- `/CLAUDE.md` - Development guidelines that reference this document