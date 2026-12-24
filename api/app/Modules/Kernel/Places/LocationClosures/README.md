# LocationClosures Module

## 🔒 INTERNAL-ONLY MODULE

**Status:** Internal-only junction table
**API Endpoints:** None (no CRUD routes)
**Management:** Auto-maintained by LocationsModel

---

## Purpose

The LocationClosures module maintains a **closure table** (also known as a nested set or hierarchical closure) for supporting efficient hierarchical location queries.

This closure table stores the ancestor-descendant relationships between all locations in the system, enabling fast traversal of location hierarchies without recursive queries.

---

## Architecture

### Closure Table Design

A closure table is a database pattern for efficiently storing and querying hierarchical/tree-structured data.

**Structure:**
- `ancestor_id`: Reference to an ancestor location
- `descendant_id`: Reference to a descendant location
- `depth`: The number of levels between ancestor and descendant
  - depth=0: A location is its own ancestor (reflexive relationship)
  - depth=1: Direct parent-child relationship
  - depth=2+: Multi-level relationships

**Example for location hierarchy:**
```
Locations:
  - Company (id=1)
    - Branch A (id=2)
      - Department A1 (id=3)
    - Branch B (id=4)

Closure Table Rows:
  (1, 1, 0) - Company is its own ancestor
  (1, 2, 1) - Company → Branch A
  (1, 3, 2) - Company → Department A1
  (1, 4, 1) - Company → Branch B
  (2, 2, 0) - Branch A is its own ancestor
  (2, 3, 1) - Branch A → Department A1
  (3, 3, 0) - Department A1 is its own ancestor
  (4, 4, 0) - Branch B is its own ancestor
```

### Auto-Maintenance

The LocationClosures table is **automatically maintained** by the LocationsModel through Eloquent model events:

```php
// In LocationsModel.php
protected static function booted()
{
    // When a location is created or updated with a new parent
    static::created(function (self $location) {
        $location->rebuildClosures();
    });

    static::updated(function (self $location) {
        if ($location->isDirty('parent_id')) {
            $location->rebuildClosures();
        }
    });

    // When a location is deleted, remove its closure records
    static::deleted(function (self $location) {
        LocationClosuresModel::query()
            ->where('descendant_id', $location->id)
            ->delete();
    });
}
```

---

## Usage (For Developers)

### Access LocationClosures Through LocationsModel

Never interact with LocationClosures directly. Instead, use the LocationsModel relationships:

**Find all ancestors of a location:**
```php
$location = LocationsModel::find(3); // Department A1
$ancestors = $location->ancestors; // Get all ancestor locations
$ancestorIds = $location->getDescendantIds(); // Get just the IDs
```

**Find all descendants of a location:**
```php
$location = LocationsModel::find(1); // Company
$descendants = $location->descendants; // Get all descendant locations
$descendantIds = $location->getDescendantIds(); // Get just the IDs
```

**Find descendants up to a certain level:**
```php
$location = LocationsModel::find(1);
$directChildren = $location->getDescendants(maxLevel: 1);
$allDescendants = $location->getDescendants(); // All levels
```

**Check if location can be a parent:**
```php
$parent = LocationsModel::find(2);
$canBeParent = $parent->canBeParentOf(3); // Prevents circular references
```

---

## Important Design Notes

### Why No CRUD API?

LocationClosures is intentionally **not exposed as an API endpoint** because:

1. **Auto-Maintained:** All changes are automatic through LocationsModel
2. **Consistency:** Direct manipulation could break the closure table integrity
3. **Complexity:** Closure table logic is complex and error-prone if manual
4. **Single Responsibility:** Location hierarchy is managed through Locations module

### Preventing Circular References

The LocationsModel automatically prevents circular references:

```php
// This won't be allowed - would create a loop
$location = LocationsModel::find(3); // Department A1
$location->parent_id = 3; // Can't be its own parent
$location->save(); // Fails validation
```

### Performance Optimization

The closure table approach provides:

- **Fast ancestor/descendant queries:** O(1) table lookups instead of recursive queries
- **Indexed structure:** Multiple indexes on key columns for efficient filtering
- **Depth tracking:** Quick queries for specific levels of the hierarchy

---

## Database Schema

**Table:** `location_closures`

```sql
CREATE TABLE location_closures (
    ancestor_id BIGINT UNSIGNED NOT NULL,
    descendant_id BIGINT UNSIGNED NOT NULL,
    depth INT NOT NULL,

    PRIMARY KEY (ancestor_id, descendant_id),
    INDEX idx_ancestor (ancestor_id),
    INDEX idx_descendant (descendant_id),
    INDEX idx_descendant_depth (descendant_id, depth),
    INDEX idx_ancestor_depth (ancestor_id, depth),

    FOREIGN KEY (ancestor_id) REFERENCES locations(id) ON DELETE CASCADE,
    FOREIGN KEY (descendant_id) REFERENCES locations(id) ON DELETE CASCADE
);
```

---

## Important: DO NOT

❌ **Do NOT create/update/delete LocationClosures records directly**
```php
// WRONG - Will break the hierarchy
LocationClosuresModel::create([
    'ancestor_id' => 1,
    'descendant_id' => 5,
    'depth' => 2
]);
```

❌ **Do NOT expose this as an API endpoint**
```php
// WRONG - These endpoints should not exist
POST   /api/location-closures/create
PUT    /api/location-closures/{id}/edit
DELETE /api/location-closures/{id}/delete
```

✅ **DO manage hierarchy through Locations module:**
```php
// CORRECT - Update parent through Locations
$location = LocationsModel::find(5);
$location->parent_id = 1; // Changes parent
$location->save(); // Automatically updates LocationClosures
```

---

## Monitoring

To verify LocationClosures integrity, you can check:

```php
// Get all locations with their ancestor count
$locations = LocationsModel::withCount('ancestors')->get();

// Rebuild closures for a specific location if needed
$location = LocationsModel::find(1);
$location->rebuildClosures();
```

---

## Related Modules

- **Locations:** Primary module for location management. Uses LocationClosures internally.
- **LocationTypes:** Categorizes locations by type
- **UserLocations:** Links users to locations

---

## Summary

| Aspect | Value |
|--------|-------|
| **Type** | Internal-only junction table |
| **Management** | Auto-maintained by LocationsModel |
| **API Routes** | None |
| **Direct Access** | Not recommended (use LocationsModel) |
| **Purpose** | Support efficient hierarchical location queries |
| **Pattern** | Closure table (nested set alternative) |

**Bottom Line:** LocationClosures is an internal implementation detail. All location hierarchy management happens through the Locations module.

---

**Last Updated:** January 29, 2026
**Status:** Internal-Only (Documented)
