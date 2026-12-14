export interface paths {
  '/account': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Your own account
     * @description The signed-in user's account and profile, and `two_factor_available`: whether email two-factor authentication is switched on for this install (`TWO_FACTOR_ENABLED`). While it is off, turning it on for an account would never ask for a code. `ui` is what the admin shows them: the sidebar item paths `hidden` for them (set per role and per user) and the `landing` page signing in takes them to, null for Home.
     */
    get: operations['getV1AdminAccount']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /**
     * Update your own profile
     * @description Sets the signed-in user's first name, last name and photo. An absent field is left as it is; an empty string clears it. `photo_url` is a site path (`/v1/blobs/…`) or an http(s) address. Returns the account and profile.
     */
    patch: operations['patchV1AdminAccount']
    trace?: never
  }
  '/account/password': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Change your own password
     * @description Changes the signed-in user's password. `current_password` must be the password in use; `password` is at least eight characters. Every other session of the account is signed out; this one stays signed in.
     */
    post: operations['postV1AdminAccountPassword']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/analytics/breakdown': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Analytics breakdown: top subjects for one event */
    get: operations['getV1AdminAnalyticsBreakdown']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/analytics/series': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Analytics time-series for one metric */
    get: operations['getV1AdminAnalyticsSeries']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/analytics/summary': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Analytics summary (KPIs incl. active users) */
    get: operations['getV1AdminAnalyticsSummary']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/api-keys': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List API keys
     * @description System-wide, paginated list of API keys with their owner and status. Optional `status` (active|expired|revoked), `q` (name search), `page`, `per_page`. Requires the `system.access` permission.
     */
    get: operations['getV1AdminApikeys']
    put?: never
    /**
     * Create an API key
     * @description Mints a new key owned by the authenticated admin. The plaintext key is returned once as `plain` and never stored. Requires `system.access`.
     */
    post: operations['postV1AdminApikeys']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/api-keys/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an API key */
    get: operations['getV1AdminApikeysByUuid']
    put?: never
    post?: never
    /**
     * Revoke an API key
     * @description Marks the key revoked so it stops authenticating immediately. The row is kept (revoked_at is set) for audit. Requires `system.access`.
     */
    delete: operations['deleteV1AdminApikeysByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/api-keys/{uuid}/rotate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Rotate an API key
     * @description Issues a new key inheriting the scopes/IPs/expiry of the old one, and sets the old key to expire at the grace deadline (`grace_hours`, default 24, max 720) or at its own original expiry, whichever is EARLIER — rotation never extends a superseded key (framework 1.71.0). Both keys work until the applied `old_expires_at`. Returns the new plaintext once. Requires `system.access`.
     */
    post: operations['postV1AdminApikeysByUuidRotate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/api-keys/{uuid}/scopes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /**
     * Replace an API key’s scopes
     * @description Overwrites the key’s scope list in place — the key value is unchanged. Used by the collections admin to grant/revoke per-collection access. Requires `system.access`.
     */
    patch: operations['patchV1AdminApikeysByUuidScopes']
    trace?: never
  }
  '/appearance/palette/brand/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Clear a brand colour
     * @description Clears the slot when nothing blocking names it (drafts, current publications, regions, layouts, saved sections, style classes); historical versions never block. 409 with `usage` when something does, 409 with `conflict` while a replacement replaces or writes to the slot. Requires `content.manage`.
     */
    delete: operations['deleteV1AdminAppearancePaletteBrandById']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/brand/{id}/replace': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Replace a brand colour
     * @description Starts a job that rewrites every current document naming the slot (drafts, current publications — as new versions — regions, layouts, saved sections, style classes) to `to`, its text colour to `contrast_to` (or the destination's own pair), then clears the slot. History is never rewritten. 409 while the slot or a destination is part of a replacement; 422 for a destination the rules refuse. Requires `content.manage`.
     */
    post: operations['postV1AdminAppearancePaletteBrandByIdReplace']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/brand/{id}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Where a brand colour is used
     * @description Blocking documents (drafts, current publications, regions, layouts, saved sections, style classes) and historical versions naming the slot or its text colour. Requires `content.manage`.
     */
    get: operations['getV1AdminAppearancePaletteBrandByIdUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/jobs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * The running brand colour replacements
     * @description Every replacement that is running, interrupted or failed. Requires `content.manage`.
     */
    get: operations['getV1AdminAppearancePaletteJobs']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/jobs/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * One brand colour replacement
     * @description Its progress and failures; a running job whose worker stopped reporting is `interrupted`, and can be resumed. Requires `content.manage`.
     */
    get: operations['getV1AdminAppearancePaletteJobsById']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/jobs/{id}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Cancel a brand colour replacement
     * @description Stops the job before its next write; what it already rewrote stays rewritten, and the slot stays configured. 409 when it already finished. Requires `content.manage`.
     */
    post: operations['postV1AdminAppearancePaletteJobsByIdCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/jobs/{id}/resume': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Resume a brand colour replacement
     * @description Runs a failed or interrupted job again. 409 for any other. Requires `content.manage`.
     */
    post: operations['postV1AdminAppearancePaletteJobsByIdResume']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/preview': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Contrast of unsaved palette values
     * @description The contrast rows, swatches and resolved light and dark values for the Appearance page's unsaved accent, neutral, page ground and palette; absent fields read the saved ones. Nothing is saved. Requires `content.manage`.
     */
    post: operations['postV1AdminAppearancePalettePreview']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/appearance/palette/replacements': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Completed brand colour replacements over a generation range
     * @description Every completed replacement record with `after < completed_generation <= through`, in completion order — the range an editor is missing. 410 `PALETTE_HISTORY_EXPIRED` when the range reaches below pruned history. Any style editor may read it: `content.edit`, `content.manage`, `templates.manage` or `styles.manage`.
     */
    get: operations['getV1AdminAppearancePaletteReplacements']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List block types
     * @description A pack's block types (Commerce, Accounts) are listed only while its capability is on; their rows are kept, not deleted, while it is off.
     */
    get: operations['getV1AdminBlocktypes']
    put?: never
    /**
     * Create a block type
     * @description `slug` is a unique lowercase identifier and IMMUTABLE after creation — it is the blocks/{slug}.twig template contract.
     */
    post: operations['postV1AdminBlocktypes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** One block type */
    get: operations['getV1AdminBlocktypesBySlug']
    put?: never
    post?: never
    /**
     * Hard-delete an UNUSED block type
     * @description Destructive cleanup for unused/mistaken types only (block-migrations spec §6): refuses while any current draft/publication, layout, region or saved section uses the type (the usage scan re-runs server-side) or while a migration is active. No force flag — deactivate is the editorial path.
     */
    delete: operations['deleteV1AdminBlocktypesBySlug']
    options?: never
    head?: never
    /** Update a block type (slug is immutable) */
    patch: operations['patchV1AdminBlocktypesBySlug']
    trace?: never
  }
  '/block-types/{slug}/activate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Reactivate a block type */
    post: operations['postV1AdminBlocktypesBySlugActivate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}/deactivate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Deactivate a block type (existing content keeps rendering/editing) */
    post: operations['postV1AdminBlocktypesBySlugDeactivate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}/instance': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * A fresh block instance of a type
     * @description The server block factory (visual builder spec §5.5): the canonical structure and defaults of a new block — no id, every blocks field an empty list, every enum field its first option, settings empty — with the type's starter content alongside for the editor to merge and to mint ids for.
     */
    post: operations['postV1AdminBlocktypesBySlugInstance']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}/migrations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List schema migrations for a block type */
    get: operations['getV1AdminBlocktypesBySlugMigrations']
    put?: never
    /**
     * Start a block-type schema migration
     * @description Runs asynchronously. `ops` is a list of `{op:"rename",from,to}` / `{op:"delete",name}`; one active migration per block type (409 — failed migrations stay active until re-driven to completion).
     */
    post: operations['postV1AdminBlocktypesBySlugMigrations']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}/migrations/{migrationUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get one block-type schema migration */
    get: operations['getV1AdminBlocktypesBySlugMigrationsByMigrationuuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/block-types/{slug}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Block type usage across current content
     * @description On-demand scan of current drafts + pinned publications (non-deleted entries, archived included, nested blocks counted), layouts, the header and footer, and saved sections. Historical versions never count. Content-type blockTypes picker allowlists are reported but never gate deletion.
     */
    get: operations['getV1AdminBlocktypesBySlugUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/cache': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Cache status
     * @description Cache driver, prefix, tag support, key count and driver stats. Requires `system.access`.
     */
    get: operations['getV1AdminCache']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/cache/clear': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Clear cache
     * @description Clears the cache. With `content_type`, only that type's delivery cache (the `thallo:type:<slug>` tag) is invalidated; otherwise the whole cache is flushed. Requires `system.access`.
     */
    post: operations['postV1AdminCacheClear']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/capabilities': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List enabled capabilities
     * @description Capabilities provided by installed packs and not disabled by the thallo.capabilities switchboard. Requires the `system.access` permission.
     */
    get: operations['getV1AdminCapabilities']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/capabilities/manage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List all registered capabilities with switchboard state
     * @description Every registered capability with requested, availability (reason/remedy) and effective state. Operator-only: requires the `system.access` permission.
     */
    get: operations['getV1AdminCapabilitiesManage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/capabilities/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Enable or disable a capability
     * @description Persists the requested state in the system-scoped switchboard. Disable is always allowed; enable refuses 409 while the owning engine cannot back the capability. Operator-only: requires the `system.access` permission.
     */
    put: operations['putV1AdminCapabilitiesById']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/capabilities/{id}/activation': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Turn on a feature
     * @description Starts the feature's activation (or joins the open one) and runs it up to the point that needs a freshly booted request. `continue: true` means send a continue. Requires the `system.access` permission.
     */
    post: operations['postV1AdminCapabilitiesByIdActivation']
    /**
     * Cancel turning on a feature
     * @description Supersedes the named activation generation and stores the feature off. Requires the `system.access` permission.
     */
    delete: operations['deleteV1AdminCapabilitiesByIdActivation']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/capabilities/{id}/activation/continue': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Continue turning on a feature
     * @description Resumes the named activation generation from its next step. Requires the `system.access` permission.
     */
    post: operations['postV1AdminCapabilitiesByIdActivationContinue']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-loss/{search}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * The places where content would disappear
     * @description What a search has found so far, and the rows from `offset` on, those that visitors see first. Only for the user who started it, for an hour. Without `content.view` there are no rows, and `rows_hidden` says how many. Requires `content.manage` or `templates.manage`.
     */
    get: operations['getV1AdminContentlossBySearch']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-loss/{search}/continue': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Go on with a search for content that would disappear
     * @description A change of theme that would hide content is refused with a search. On a large site it takes several requests: send this until `complete` is true, and go on with the id of the last answer, which is another one where the block types have changed. Only for the user who started it, for an hour. Without `content.view` there are no rows, and `rows_hidden` says how many. Requires `content.manage` or `templates.manage`.
     */
    post: operations['postV1AdminContentlossBySearchContinue']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List collections */
    get: operations['getV1AdminCollections']
    put?: never
    /** Create a collection */
    post: operations['postV1AdminCollections']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a collection */
    get: operations['getV1AdminCollectionsByName']
    put?: never
    post?: never
    /** Drop a collection (guarded) */
    delete: operations['deleteV1AdminCollectionsByName']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/access': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Replace the access policy */
    patch: operations['patchV1AdminCollectionsByNameAccess']
    trace?: never
  }
  '/collections/{name}/field-order': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Reorder a collection’s fields */
    patch: operations['patchV1AdminCollectionsByNameFieldorder']
    trace?: never
  }
  '/collections/{name}/fields': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Add a field */
    post: operations['postV1AdminCollectionsByNameFields']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/fields/{field}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Drop a field (guarded) */
    delete: operations['deleteV1AdminCollectionsByNameFieldsByField']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/indexes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Add an index */
    post: operations['postV1AdminCollectionsByNameIndexes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/indexes/{field}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Remove an index */
    delete: operations['deleteV1AdminCollectionsByNameIndexesByField']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/rows': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List rows in a collection */
    get: operations['getV1AdminCollectionsByNameRows']
    put?: never
    /** Create a row */
    post: operations['postV1AdminCollectionsByNameRows']
    /** Delete all rows in a collection (guarded) */
    delete: operations['deleteV1AdminCollectionsByNameRows']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/collections/{name}/rows/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a row by UUID */
    get: operations['getV1AdminCollectionsByNameRowsByUuid']
    put?: never
    post?: never
    /** Delete a row */
    delete: operations['deleteV1AdminCollectionsByNameRowsByUuid']
    options?: never
    head?: never
    /** Update a row */
    patch: operations['patchV1AdminCollectionsByNameRowsByUuid']
    trace?: never
  }
  '/commerce/addons/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Delete an add-on definition */
    delete: operations['thalloCommerceAdminAddonsDestroy']
    options?: never
    head?: never
    /** Update an add-on definition */
    patch: operations['thalloCommerceAdminAddonsUpdate']
    trace?: never
  }
  '/commerce/attribute-values/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Delete an attribute value */
    delete: operations['thalloCommerceAdminAttributeValuesDestroy']
    options?: never
    head?: never
    /** Update an attribute value */
    patch: operations['thalloCommerceAdminAttributeValuesUpdate']
    trace?: never
  }
  '/commerce/attributes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List attributes */
    get: operations['thalloCommerceAdminAttributesIndex']
    put?: never
    /** Create an attribute */
    post: operations['thalloCommerceAdminAttributesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/attributes/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an attribute */
    get: operations['thalloCommerceAdminAttributesShow']
    put?: never
    post?: never
    /** Delete an attribute */
    delete: operations['thalloCommerceAdminAttributesDestroy']
    options?: never
    head?: never
    /** Update an attribute */
    patch: operations['thalloCommerceAdminAttributesUpdate']
    trace?: never
  }
  '/commerce/attributes/{uuid}/values': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Create an attribute value */
    post: operations['thalloCommerceAdminAttributesValuesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/categories': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List categories */
    get: operations['thalloCommerceAdminCategoriesIndex']
    put?: never
    /** Create a category */
    post: operations['thalloCommerceAdminCategoriesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/categories/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a category */
    get: operations['thalloCommerceAdminCategoriesShow']
    put?: never
    post?: never
    /** Delete a category */
    delete: operations['thalloCommerceAdminCategoriesDestroy']
    options?: never
    head?: never
    /** Update a category */
    patch: operations['thalloCommerceAdminCategoriesUpdate']
    trace?: never
  }
  '/commerce/customers': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List customers aggregated from orders */
    get: operations['thalloCommerceAdminCustomersIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/customers/{key}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a customer aggregate and recent orders */
    get: operations['thalloCommerceAdminCustomersShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/discounts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List discounts */
    get: operations['thalloCommerceAdminDiscountsIndex']
    put?: never
    /** Create a discount */
    post: operations['thalloCommerceAdminDiscountsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/discounts/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a discount */
    get: operations['thalloCommerceAdminDiscountsShow']
    put?: never
    post?: never
    /** Delete a discount */
    delete: operations['thalloCommerceAdminDiscountsDestroy']
    options?: never
    head?: never
    /** Update a discount */
    patch: operations['thalloCommerceAdminDiscountsUpdate']
    trace?: never
  }
  '/commerce/downloads/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Detach a download from a variant */
    delete: operations['thalloCommerceAdminDownloadsDetach']
    options?: never
    head?: never
    /** Update a download definition */
    patch: operations['thalloCommerceAdminDownloadsUpdate']
    trace?: never
  }
  '/commerce/emails': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get order-email template switches */
    get: operations['thalloCommerceAdminEmailsShow']
    /** Update order-email template switches (null clears back to the default) */
    put: operations['thalloCommerceAdminEmailsUpdate']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/entries': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Search content entries for the linkage picker */
    get: operations['thalloCommerceAdminEntriesSearch']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/entries/{entryUuid}/link': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Product link lookup (by entry uuid) */
    get: operations['thalloCommerceAdminEntriesLinkShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/grants/{uuid}/refund-access-override': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Set a refund-access override for a grant */
    put: operations['thalloCommerceAdminGrantsRefundOverrideSet']
    post?: never
    /** Clear a grant refund-access override */
    delete: operations['thalloCommerceAdminGrantsRefundOverrideClear']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/grants/{uuid}/revoke': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Revoke a digital-download grant */
    post: operations['thalloCommerceAdminGrantsRevoke']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/locations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List stock locations */
    get: operations['thalloCommerceAdminLocationsIndex']
    put?: never
    /**
     * Create a stock location
     * @description A tenant's first location is always its default (Main / MAIN), created on demand; a location created here is never the default. Use the default endpoint to move it.
     */
    post: operations['thalloCommerceAdminLocationsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/locations/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get a stock location
     * @description Includes `units_held`: the total units held at the location across every variant.
     */
    get: operations['thalloCommerceAdminLocationsShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Update a stock location */
    patch: operations['thalloCommerceAdminLocationsUpdate']
    trace?: never
  }
  '/commerce/locations/{uuid}/archive': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Archive a stock location
     * @description Refused (409) for the default location or a location still holding stock. An archived location rejects claims, adjustments, restocks and transfers into it.
     */
    post: operations['thalloCommerceAdminLocationsArchive']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/locations/{uuid}/default': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Make a stock location the default
     * @description Moves the tenant default marker to this location in one revision-guarded unit. An archived location cannot become the default.
     */
    post: operations['thalloCommerceAdminLocationsDefault']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/locations/{uuid}/unarchive': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Unarchive a stock location */
    post: operations['thalloCommerceAdminLocationsUnarchive']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/marketplace': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get marketplace status, workspace settings, and the seller list for activation */
    get: operations['thalloCommerceAdminMarketplaceShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/marketplace/activate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Activate marketplace mode for this workspace */
    post: operations['thalloCommerceAdminMarketplaceActivate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/marketplace/commission': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Set the workspace (fallback) commission policy */
    put: operations['thalloCommerceAdminMarketplaceCommission']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/marketplace/deactivate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Deactivate marketplace mode for this workspace (non-destructive) */
    post: operations['thalloCommerceAdminMarketplaceDeactivate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/marketplace/master': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Switch marketplace mode on or off for this install (null clears to the env default) */
    put: operations['thalloCommerceAdminMarketplaceMaster']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/media/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Detach media from a product */
    delete: operations['thalloCommerceAdminMediaDetach']
    options?: never
    head?: never
    /** Update product media */
    patch: operations['thalloCommerceAdminMediaUpdate']
    trace?: never
  }
  '/commerce/meta': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Commerce admin settings + effective permission flags */
    get: operations['thalloCommerceAdminMeta']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List orders */
    get: operations['thalloCommerceAdminOrdersIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/drafts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List draft orders */
    get: operations['thalloCommerceAdminOrdersDraftsIndex']
    put?: never
    /** Create a draft order */
    post: operations['thalloCommerceAdminOrdersDraftsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a draft order */
    get: operations['thalloCommerceAdminOrdersDraftsShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Update a draft order */
    patch: operations['thalloCommerceAdminOrdersDraftsUpdate']
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Cancel a draft order */
    post: operations['thalloCommerceAdminOrdersDraftsCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}/finalize': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Finalize a draft order */
    post: operations['thalloCommerceAdminOrdersDraftsFinalize']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}/lines': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Add a line to a draft order
     * @description Optional `operation_id` (1-64 of letters, digits, `.`, `_`, `:`, `-`) makes the request apply once per draft: the first request with an ID is applied and recorded with it, and the response carries `operation: {id, line_uuid, replayed: false}`. A repeat with the same ID and the same change changes nothing and returns the current draft with `replayed: true` (200), even when it carries a now-stale `expected_revision` or the line was since removed. The same ID with a different change is a 409 with `conflict: operation_id`. A request refused by `expected_revision` records nothing, so the same ID can be sent again.
     */
    post: operations['thalloCommerceAdminOrdersDraftsLinesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}/lines/{lineUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Remove a draft order line */
    delete: operations['thalloCommerceAdminOrdersDraftsLinesDestroy']
    options?: never
    head?: never
    /**
     * Update a draft order line
     * @description Optional `operation_id` (1-64 of letters, digits, `.`, `_`, `:`, `-`) makes the request apply once per draft: the first request with an ID is applied and recorded with it, and the response carries `operation: {id, line_uuid, replayed: false}`. A repeat with the same ID and the same change changes nothing and returns the current draft with `replayed: true` (200), even when it carries a now-stale `expected_revision` or the line was since removed. The same ID with a different change is a 409 with `conflict: operation_id`. A request refused by `expected_revision` records nothing, so the same ID can be sent again.
     */
    patch: operations['thalloCommerceAdminOrdersDraftsLinesUpdate']
    trace?: never
  }
  '/commerce/orders/drafts/{uuid}/recalculate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Recalculate a draft order */
    post: operations['thalloCommerceAdminOrdersDraftsRecalculate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/export': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Export orders as CSV (app-owned, temporary) */
    get: operations['thalloCommerceAdminOrdersExport']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/search': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Search orders (app-owned, temporary) */
    get: operations['thalloCommerceAdminOrdersSearch']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order */
    get: operations['thalloCommerceAdminOrdersShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/artifact': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Permanently delete a canceled draft artifact */
    delete: operations['thalloCommerceAdminOrdersArtifactDestroy']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Cancel an order */
    post: operations['thalloCommerceAdminOrdersCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/complete-sale': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Complete an in-store sale */
    post: operations['thalloCommerceAdminOrdersCompleteSale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/fulfill': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Fulfill an order */
    post: operations['thalloCommerceAdminOrdersFulfill']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/invoice-data': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get invoice data for an order */
    get: operations['thalloCommerceAdminOrdersInvoiceData']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/mark-paid': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Mark an order paid */
    post: operations['thalloCommerceAdminOrdersMarkPaid']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/notes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order's notes */
    get: operations['thalloCommerceAdminOrdersNotesIndex']
    put?: never
    /** Add a note to an order */
    post: operations['thalloCommerceAdminOrdersNotesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/payment-link': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order's payment link state */
    get: operations['thalloCommerceAdminOrdersPaymentLinkShow']
    put?: never
    /** Create a payment link for an order */
    post: operations['thalloCommerceAdminOrdersPaymentLinkStore']
    /** Revoke an order's payment link */
    delete: operations['thalloCommerceAdminOrdersPaymentLinkDestroy']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/payment-link/send': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Email an order's payment link (current or regenerated) */
    post: operations['thalloCommerceAdminOrdersPaymentLinkSend']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/payments': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Order payment summary */
    get: operations['thalloCommerceAdminOrdersPayments']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{uuid}/refunds': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List refunds for an order */
    get: operations['thalloCommerceAdminOrdersRefundsIndex']
    put?: never
    /**
     * Issue an order refund
     * @description Requires an Idempotency-Key header. Omitting `amount` refunds the remaining balance. Each line returns `quantity` units (0 for a money-only line) and must stay within the order line's quantity less the units on that line's earlier non-failed refunds. When lines are sent, the amount not assigned to them must not exceed the order's shipping less what earlier refunds left unassigned; a refund with no lines, or on a marketplace-partitioned order (whose unassigned part is marketplace-funded), is not bound by this. Top-level `restock` is the default for every line; a line may set its own `restock` (boolean). A restocking line needs quantity greater than zero, and `restock: true` with no lines is refused.
     */
    post: operations['thalloCommerceAdminOrdersRefundsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List products */
    get: operations['thalloCommerceAdminProductsIndex']
    put?: never
    /** Create a product */
    post: operations['thalloCommerceAdminProductsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/bulk-status': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk update product status */
    post: operations['thalloCommerceAdminProductsBulkStatus']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{productUuid}/link': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Product link projection (by product uuid) */
    get: operations['thalloCommerceAdminProductsLinkShow']
    /** Link a product to a content entry */
    put: operations['thalloCommerceAdminProductsLinkSet']
    post?: never
    /** Unlink a product from its content entry */
    delete: operations['thalloCommerceAdminProductsLinkUnset']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a product */
    get: operations['thalloCommerceAdminProductsShow']
    put?: never
    post?: never
    /** Delete a product */
    delete: operations['thalloCommerceAdminProductsDestroy']
    options?: never
    head?: never
    /** Update a product */
    patch: operations['thalloCommerceAdminProductsUpdate']
    trace?: never
  }
  '/commerce/products/{uuid}/addons': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List add-on definitions for a product */
    get: operations['thalloCommerceAdminProductsAddonsIndex']
    put?: never
    /** Create an add-on definition for a product */
    post: operations['thalloCommerceAdminProductsAddonsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/attributes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the attributes attached to a product */
    get: operations['thalloCommerceAdminProductsAttributesIndex']
    /** Set the attributes attached to a product */
    put: operations['thalloCommerceAdminProductsAttributesSet']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/categories': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the categories attached to a product */
    get: operations['thalloCommerceAdminProductsCategoriesIndex']
    /** Set the categories attached to a product */
    put: operations['thalloCommerceAdminProductsCategoriesSet']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/children': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the children attached to a grouped product */
    get: operations['thalloCommerceAdminProductsChildrenIndex']
    /** Set the children attached to a grouped product */
    put: operations['thalloCommerceAdminProductsChildrenSet']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/media': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the media attached to a product */
    get: operations['thalloCommerceAdminProductsMediaIndex']
    put?: never
    /** Attach media to a product */
    post: operations['thalloCommerceAdminProductsMediaAttach']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/media/order': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Reorder product media */
    put: operations['thalloCommerceAdminProductsMediaReorder']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/orders': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Recent orders and windowed activity for a product */
    get: operations['thalloCommerceAdminProductsOrdersIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/stock': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the stock levels for a product's variants */
    get: operations['thalloCommerceAdminProductsStockIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/tags': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the tags attached to a product */
    get: operations['thalloCommerceAdminProductsTagsIndex']
    /** Set the tags attached to a product */
    put: operations['thalloCommerceAdminProductsTagsSet']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{uuid}/variants': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Create a product variant */
    post: operations['thalloCommerceAdminProductsVariantsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/refunds': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List refunds across orders */
    get: operations['thalloCommerceAdminRefundsList']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/refunds/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a refund */
    get: operations['thalloCommerceAdminRefundsShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reports/customers': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Customers report: new vs returning customer counts over a date window */
    get: operations['thalloCommerceAdminReportsCustomers']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reports/products': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Products report: ranked variant sales with line-attributed refunds over a date window
     * @description `revenue_minor` and `attributed_refunded_minor` are gross (price × quantity; refund amounts as entered). `net_sales_minor` is sales after discounts, excluding tax, and `net_refunded_minor` the net part of the refunds. Each item also carries cost from the order lines' cost snapshots: `cost_minor` is the known cost of units sold minus units refunded in the window (null when no unit has a known cost); `sold_quantity_without_cost` and `refunded_quantity_without_cost` count units whose cost is unknown (never treated as 0, never netted); `gross_margin_minor` is `net_sales_minor` - `net_refunded_minor` - `cost_minor`, or null when either unknown count is above 0. Three reliability counts flag figures the margin cannot trust: `sold_quantity_without_net` (units sold in the window on order lines with no recorded net split, whose net sales fell back to the line total), `refund_lines_without_net` (refund lines, of any quantity, completed in the window against such order lines, whose net part fell back to the amount as entered) and `unattributed_refund_count` (refunds completed in the window with no refund lines, on orders containing the variant, which no row can account for). `gross_margin_minor` is also null whenever any of the three is above 0.
     */
    get: operations['thalloCommerceAdminReportsProducts']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reports/sales': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Sales report: gross/net revenue, refunds, and AOV over a date window */
    get: operations['thalloCommerceAdminReportsSales']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reports/stock': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Stock report: point-in-time out-of-stock and low-stock variants */
    get: operations['thalloCommerceAdminReportsStock']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reviews': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List reviews */
    get: operations['thalloCommerceAdminReviewsIndex']
    put?: never
    /** Create a review */
    post: operations['thalloCommerceAdminReviewsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reviews/bulk': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk moderate reviews */
    post: operations['thalloCommerceAdminReviewsBulk']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reviews/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a review */
    get: operations['thalloCommerceAdminReviewsShow']
    put?: never
    post?: never
    /** Delete a review */
    delete: operations['thalloCommerceAdminReviewsDestroy']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reviews/{uuid}/approve': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Approve a review */
    post: operations['thalloCommerceAdminReviewsApprove']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/reviews/{uuid}/spam': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Mark a review as spam */
    post: operations['thalloCommerceAdminReviewsSpam']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/settings': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get store settings (effective, default, overridden per key) */
    get: operations['thalloCommerceAdminSettingsShow']
    /** Update store settings (null/blank clears a field back to its default) */
    put: operations['thalloCommerceAdminSettingsUpdate']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/shipping/classes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List shipping classes */
    get: operations['thalloCommerceAdminShippingClassesIndex']
    put?: never
    /** Create a shipping class */
    post: operations['thalloCommerceAdminShippingClassesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/shipping/classes/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping class */
    get: operations['thalloCommerceAdminShippingClassesShow']
    put?: never
    post?: never
    /** Delete a shipping class */
    delete: operations['thalloCommerceAdminShippingClassesDestroy']
    options?: never
    head?: never
    /** Update a shipping class */
    patch: operations['thalloCommerceAdminShippingClassesUpdate']
    trace?: never
  }
  '/commerce/shipping/methods/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping method */
    get: operations['thalloCommerceAdminShippingMethodsShow']
    put?: never
    post?: never
    /** Delete a shipping method */
    delete: operations['thalloCommerceAdminShippingMethodsDestroy']
    options?: never
    head?: never
    /** Update a shipping method */
    patch: operations['thalloCommerceAdminShippingMethodsUpdate']
    trace?: never
  }
  '/commerce/shipping/zones': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List shipping zones */
    get: operations['thalloCommerceAdminShippingZonesIndex']
    put?: never
    /** Create a shipping zone */
    post: operations['thalloCommerceAdminShippingZonesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/shipping/zones/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping zone */
    get: operations['thalloCommerceAdminShippingZonesShow']
    put?: never
    post?: never
    /** Delete a shipping zone */
    delete: operations['thalloCommerceAdminShippingZonesDestroy']
    options?: never
    head?: never
    /** Update a shipping zone */
    patch: operations['thalloCommerceAdminShippingZonesUpdate']
    trace?: never
  }
  '/commerce/shipping/zones/{uuid}/locations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Replace a shipping zone's locations */
    put: operations['thalloCommerceAdminShippingZonesLocationsSet']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/shipping/zones/{uuid}/methods': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List a shipping zone's methods */
    get: operations['thalloCommerceAdminShippingZonesMethodsIndex']
    put?: never
    /** Create a shipping method */
    post: operations['thalloCommerceAdminShippingZonesMethodsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/stock/movements': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List stock movements
     * @description Read-only stock movement history, newest first. Each row is `{uuid, variant_uuid, product_uuid, product_name, sku, location_uuid, delta, reason, reference_uuid, unit_cost, note, created_at}`; `product_uuid`/`product_name`/`sku` name what moved (null when the variant no longer exists); `unit_cost` is the cost snapshot written with the movement (null when unknown) and `note` the manual-adjustment note. A transfer writes a `transfer_out` and a `transfer_in` row per line with `reference_uuid` = the transfer uuid. `write_off=1` returns only write-off reasons (built-in plus configured), combined with the other filters; while `commerce.stock.adjustment_reasons` is invalid that filter fails (500) and the unfiltered history still works.
     */
    get: operations['thalloCommerceAdminStockMovements']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/stock/write-offs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Write-off totals
     * @description Totals of the write-off movements (built-in plus configured write-off reasons), optionally narrowed by `variant_uuid`, `location_uuid` and inclusive `from`/`to` days (UTC). Returns `{reasons: [{reason, movement_count, quantity, cost_minor, quantity_without_cost}], totals: {...}}` with every effective write-off reason listed (zeros included). `quantity` is units written off; `cost_minor` values them at each movement's cost snapshot and `quantity_without_cost` counts the units with no snapshot, which `cost_minor` leaves out. The two cost figures are removed for callers the cost access policy does not let view costs. While `commerce.stock.adjustment_reasons` is invalid this endpoint fails (500).
     */
    get: operations['thalloCommerceAdminStockWriteoffs']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/stock/transfers': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Transfer stock between locations
     * @description Idempotent on `idempotency_key`: the first request moves the stock and returns 201; repeating it with the same body moves nothing and returns 200 with the same transfer; the same key with a different body is a 409. Only per-location levels move; variant totals never change. A line the source cannot cover is a 422 on `lines` whose `error.details.shortages` lists every short line as `{variant_uuid, requested, available}`; nothing is moved then. An unknown or another tenant's `from`/`to`, or an archived `to`, is a 422 on that field.
     */
    post: operations['thalloCommerceAdminStockTransfer']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/stock/transfers/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a stock transfer */
    get: operations['thalloCommerceAdminStockTransfersShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/stock/{variantUuid}/adjust': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Adjust variant stock
     * @description Adjusts stock at `location_uuid` (omitted: the tenant default location). `quantity` is the variant's tenant-wide total afterwards; `location_uuid` is the resolved location and `location_quantity` its level afterwards. An untracked variant has no per-location levels, so its `location_quantity` is always 0 while `quantity` still reflects the adjustment. An unknown, another tenant's or an archived `location_uuid` is a 422 on `location_uuid`; a negative delta the location cannot cover is a 422 on `quantity`. `reason` must be a manual reason (built-in or configured); a system reason or an unknown one is a 422 on `reason`, and a direction-bound reason with a delta of the wrong sign a 422 on `delta`. `unit_cost` (a receipt cost, `>= 0`) is accepted only with `received` and is stored on the movement, never on the variant's `cost_price`. `note` is optional free text (trimmed, at most 255 characters). While `commerce.stock.adjustment_reasons` is invalid, every adjustment is refused with a 500 and nothing is written.
     */
    post: operations['thalloCommerceAdminStockAdjust']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/tags': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List tags */
    get: operations['thalloCommerceAdminTagsIndex']
    put?: never
    /** Create a tag */
    post: operations['thalloCommerceAdminTagsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/tags/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a tag */
    get: operations['thalloCommerceAdminTagsShow']
    put?: never
    post?: never
    /** Delete a tag */
    delete: operations['thalloCommerceAdminTagsDestroy']
    options?: never
    head?: never
    /** Rename a tag */
    patch: operations['thalloCommerceAdminTagsUpdate']
    trace?: never
  }
  '/commerce/tax/rates': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List tax rates */
    get: operations['thalloCommerceAdminTaxRatesIndex']
    put?: never
    /** Create a tax rate */
    post: operations['thalloCommerceAdminTaxRatesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/tax/rates/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a tax rate */
    get: operations['thalloCommerceAdminTaxRatesShow']
    put?: never
    post?: never
    /** Delete a tax rate */
    delete: operations['thalloCommerceAdminTaxRatesDestroy']
    options?: never
    head?: never
    /** Update a tax rate */
    patch: operations['thalloCommerceAdminTaxRatesUpdate']
    trace?: never
  }
  '/commerce/variants/bulk-price': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk update variant prices */
    post: operations['thalloCommerceAdminVariantsBulkPrice']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/variants/lookup': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Look up variants by a scanned code
     * @description Exact, case-sensitive barcode match within the tenant (at most 50 items); when no barcode matches, exact, case-sensitive SKU match. Returns `matched_on` (`barcode`, `sku` or null) and `items`; a miss is 200 with no items. Each item is `{variant_uuid, product_uuid, product_name, product_status, sku, barcode, option_values, price, currency, status, quantity, admin_draft_eligible, admin_draft_ineligible_reason}`; `option_values` is the variant's option map (e.g. `{"Size":"M","Colour":"Blue"}`), `{}` when it has none; `quantity` is null for untracked stock. Variants of deleted products are not matched. Archived products and inactive variants are included but ineligible (`unavailable`). Items never include cost.
     */
    get: operations['thalloCommerceAdminVariantsLookup']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/variants/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Update a product variant */
    patch: operations['thalloCommerceAdminVariantsUpdate']
    trace?: never
  }
  '/commerce/variants/{uuid}/downloads': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List downloads for a variant */
    get: operations['thalloCommerceAdminVariantsDownloadsIndex']
    put?: never
    /** Attach a download to a digital variant */
    post: operations['thalloCommerceAdminVariantsDownloadsAttach']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-types': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List content types
     * @description Each item includes its full field schema.
     */
    get: operations['getV1AdminContenttypes']
    put?: never
    /**
     * Create a content type
     * @description `slug` must be a unique lowercase identifier. Filterable-field indexes are built out-of-band after commit.
     */
    post: operations['postV1AdminContenttypes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-types/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get a content type by slug
     * @description Includes the full field schema.
     */
    get: operations['getV1AdminContenttypesBySlug']
    put?: never
    post?: never
    /**
     * Delete a content type
     * @description Soft-delete: existing entries stay in storage but the model is hidden from listing and delivery.
     */
    delete: operations['deleteV1AdminContenttypesBySlug']
    options?: never
    head?: never
    /**
     * Update content-type metadata
     * @description Non-schema metadata only (slug immutable; schema has its own endpoint). Changing public_delivery or mount_at_root purges the render page cache.
     */
    patch: operations['patchV1AdminContenttypesBySlug']
    trace?: never
  }
  '/content-types/{slug}/migrations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List schema migrations for a content type */
    get: operations['getV1AdminContenttypesBySlugMigrations']
    put?: never
    /**
     * Start a destructive schema migration
     * @description Runs asynchronously. `ops` is a list of `{op:"rename",from,to}` / `{op:"delete",name}`; only one migration per type may run at a time (409).
     */
    post: operations['postV1AdminContenttypesBySlugMigrations']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-types/{slug}/migrations/{migrationUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get one schema migration */
    get: operations['getV1AdminContenttypesBySlugMigrationsByMigrationuuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-types/{slug}/redirects': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List redirects for a content type
     * @description Returns the manual redirects defined for the content type named by `slug` (optionally filtered by `?locale=`), each with its resolved target state (live/broken).
     */
    get: operations['getV1AdminContenttypesBySlugRedirects']
    put?: never
    /**
     * Create a redirect for a content type
     * @description Adds a manual SEO redirect (301/302/308) from a source slug to a target URL or entry, scoped to the content type named by `slug`.
     */
    post: operations['postV1AdminContenttypesBySlugRedirects']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/content-types/{slug}/schema': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /**
     * Update a content type's field schema
     * @description Replaces the schema wholesale (not a merge) and bumps the schema version. Filterable-field indexes are rebuilt out-of-band after commit.
     */
    patch: operations['patchV1AdminContenttypesBySlugSchema']
    trace?: never
  }
  '/docs/setup': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Set up a documentation section
     * @description Creates the content type a docs section needs (title, summary, section, order, a plain-text Markdown body, source_path, edit_url) and adds it to the listing types, so `/{type}` is an index and `/{type}/{page}` a page. Idempotent. Requires `content.manage`.
     */
    post: operations['postV1AdminDocsSetup']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List entries of a content type (draft-inclusive)
     * @description Returns a page of entries for the content type named by `type` (slug), INCLUDING drafts/scheduled/unpublished entries (this is the admin authoring list, not the published delivery feed). Each row has a derived `display_title`, editorial `status` (draft|scheduled|published), the `locales` present, and `updated_at`. Offset paged via `page`/`perPage`; `q` filters on the display title. Requires the `content.view` permission.
     */
    get: operations['getV1AdminEntries']
    put?: never
    /**
     * Create an entry
     * @description Seeds an empty draft in the given `locale` (defaults to the i18n default).
     */
    post: operations['postV1AdminEntries']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get an entry
     * @description Identity and status only, not field content — use the draft endpoint for values.
     */
    get: operations['getV1AdminEntriesByUuid']
    put?: never
    post?: never
    /**
     * Delete an entry
     * @description Soft-delete; refused (409) while published content still references the entry.
     */
    delete: operations['deleteV1AdminEntriesByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/draft/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get an entry's draft for a locale
     * @description Returns field values plus the `lock_version` to echo back on save.
     */
    get: operations['getV1AdminEntriesByUuidDraftByLocale']
    /**
     * Save an entry's draft (optimistic-locked)
     * @description Optimistic-locked: pass the `lock_version` from the last read; a stale value yields 409 carrying the current draft so the client can rebase.
     */
    put: operations['putV1AdminEntriesByUuidDraftByLocale']
    post?: never
    /**
     * Discard an entry draft
     * @description Drops the working draft only; published content is untouched.
     */
    delete: operations['deleteV1AdminEntriesByUuidDraftByLocale']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/draft/{locale}/restore': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Restore a version into the draft
     * @description Loads one of this entry's retained versions by id, on the server, and saves it as the draft (its brand colours stay trusted for later saves). Requires `content.edit`.
     */
    post: operations['postV1AdminEntriesByUuidDraftByLocaleRestore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/locales': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List entry locale variants
     * @description Per-locale draft, publication, and route state — the entry's translation status.
     */
    get: operations['getV1AdminEntriesByUuidLocales']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/locales/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Create an entry locale draft
     * @description Optionally seeds the new draft by copying the current draft from `source_locale`.
     */
    post: operations['postV1AdminEntriesByUuidLocalesByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/preview/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Mint a short-lived preview token
     * @description The returned token is the bearer capability for the unauthenticated `GET /v1/preview/{token}`. An optional `version_uuid` pins a historical version instead of the current draft.
     */
    post: operations['postV1AdminEntriesByUuidPreviewByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/preview/{locale}/apply': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Apply working fields as an ephemeral preview
     * @description Validates the submitted fields with the same guards as a draft save and stashes the cleaned result so the preview session renders unsaved work. Nothing is persisted; a successful draft save clears the stash.
     */
    post: operations['postV1AdminEntriesByUuidPreviewByLocaleApply']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/publish/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Publish an entry's draft
     * @description Snapshots the current draft into an immutable version, pins it, and makes it visible to the delivery API.
     */
    post: operations['postV1AdminEntriesByUuidPublishByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/rollback/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Roll back to a previous version
     * @description Re-pins an existing `version_uuid` as the published version; no new version is created.
     */
    post: operations['postV1AdminEntriesByUuidRollbackByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/routes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List entry routes
     * @description Route slugs assigned across all the entry's locales.
     */
    get: operations['getV1AdminEntriesByUuidRoutes']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/routes/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Assign an entry route
     * @description Replaces any existing route slug for the entry+locale.
     */
    put: operations['putV1AdminEntriesByUuidRoutesByLocale']
    post?: never
    /**
     * Remove an entry route
     * @description Idempotent — succeeds even when no route is assigned.
     */
    delete: operations['deleteV1AdminEntriesByUuidRoutesByLocale']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/schedules': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List an entry's schedules */
    get: operations['getV1AdminEntriesByUuidSchedules']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/schedules/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Schedule a publish/unpublish */
    post: operations['postV1AdminEntriesByUuidSchedulesByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/schedules/{scheduleUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Cancel a pending schedule */
    delete: operations['deleteV1AdminEntriesByUuidSchedulesByScheduleuuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/unpublish/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Unpublish an entry
     * @description Removes the publication pin (versions are retained); idempotent — succeeds even when nothing is published.
     */
    post: operations['postV1AdminEntriesByUuidUnpublishByLocale']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/entries/{uuid}/versions/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List entry versions
     * @description Immutable published versions, newest first.
     */
    get: operations['getV1AdminEntriesByUuidVersionsByLocale']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/extensions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List installed extensions
     * @description Installed glueful-extension packages with version, provider, dependencies and enabled state. Requires the `system.access` permission.
     */
    get: operations['getV1AdminExtensions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/extensions/disable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Disable an installed extension
     * @description Disables the extension through the shared schema executor (never any schema change — tables and data are preserved). Requires the `system.access` permission.
     */
    post: operations['postV1AdminExtensionsDisable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/extensions/enable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Enable an installed extension
     * @description Migrates the extension schema first, then enables it — the shared schema executor serializes the whole operation and records its truthful outcome. Requires the `system.access` permission.
     */
    post: operations['postV1AdminExtensionsEnable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/extensions/{vendor}/{name}/readme': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Render an installed extension README
     * @description Renders the README of an installed glueful-extension package to safe HTML (CommonMark, raw HTML escaped, unsafe links blocked, images stripped). The package path is resolved through the installed-extension registry, never from the request. Cacheable via ETag. Requires the `system.access` permission.
     */
    get: operations['getV1AdminExtensionsByVendorByNameReadme']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List form submissions
     * @description Stored contact-form submissions newest-first, optionally filtered by `form_key` and `status` (unread|read). Requires `content.manage`.
     */
    get: operations['getV1AdminFormsubmissions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/delete': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Delete several submissions
     * @description Permanently removes the named submissions (up to 500); unknown uuids are ignored. Requires `content.manage`.
     */
    post: operations['postV1AdminFormsubmissionsDelete']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/export.csv': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Export submissions as CSV
     * @description Streams the filtered submissions as CSV: fixed metadata columns unioned with every field key seen across the rows. Requires `content.manage`.
     */
    get: operations['getV1AdminFormsubmissionsExportcsv']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/forms': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Forms with submissions
     * @description Each form that has submissions: its key, latest name and count, for the per-form filter. Requires `content.manage`.
     */
    get: operations['getV1AdminFormsubmissionsForms']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/unread-count': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Unread submission count
     * @description The number of unread submissions, for the sidebar badge. Requires `content.manage`.
     */
    get: operations['getV1AdminFormsubmissionsUnreadcount']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Read one submission
     * @description The full submission: the sealed field snapshot (labels/types the visitor saw) and the normalized values. Requires `content.manage`.
     */
    get: operations['getV1AdminFormsubmissionsByUuid']
    put?: never
    post?: never
    /**
     * Delete a submission
     * @description Permanently removes one submission. Requires `content.manage`.
     */
    delete: operations['deleteV1AdminFormsubmissionsByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/form-submissions/{uuid}/read': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /**
     * Mark a submission read
     * @description Flips status to `read` (idempotent). Requires `content.manage`.
     */
    patch: operations['patchV1AdminFormsubmissionsByUuidRead']
    trace?: never
  }
  '/health': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * System health
     * @description Overall health (database, cache, extensions, config) plus runtime info (version, PHP, memory, disk). Read-only. Requires `system.access`.
     */
    get: operations['getV1AdminHealth']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/icons': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List vendored icons
     * @description Bare icon names from the render pack's vendored set (lucide|brands), sorted. The icon picker's source of truth — parity with icon() by construction. Requires `content.view`.
     */
    get: operations['getV1AdminIcons']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/download': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Download an export result
     * @description Streams the NDJSON result of a completed export job (concatenating its result files). Requires `content.manage`.
     */
    get: operations['getV1AdminImportexportJobsByUuidDownload']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/upload': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Upload an import file
     * @description Stores an import source file on the uploads disk — an NDJSON bundle, a CSV, a Markdown file, a WordPress export or a .zip of Markdown files — and returns its {disk, path} for POST /import-export/imports. Requires `content.manage`.
     */
    post: operations['postV1AdminImportexportUpload']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/locales/{locale}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get locale content usage counts
     * @description Returns the number of published and draft entries that exist in the given locale. Use this before disabling a locale to warn when published content would be hidden. Requires the `content.manage` permission.
     */
    get: operations['getV1AdminLocalesByLocaleUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/media': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List media
     * @description Paginated blob library. Optional `type` (image|video|audio|doc), `q` (name search), `page`, `per_page`. Requires the `content.view` permission.
     */
    get: operations['getV1AdminMedia']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/media/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a media item */
    get: operations['getV1AdminMediaByUuid']
    put?: never
    post?: never
    /**
     * Delete a media item
     * @description Soft-deletes the blob (status=deleted). Requires the `content.manage` permission.
     */
    delete: operations['deleteV1AdminMediaByUuid']
    options?: never
    head?: never
    /**
     * Update media metadata
     * @description Updates the title (blob name) and the CMS sidecar (alt text, caption, tags). Requires the `content.manage` permission.
     */
    patch: operations['patchV1AdminMediaByUuid']
    trace?: never
  }
  '/media/{uuid}/optimize': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Optimize an image
     * @description Re-encodes the image to reduce file size (dimensions unchanged) and writes it back to the same blob. Requires glueful/media and the `content.manage` permission.
     */
    post: operations['postV1AdminMediaByUuidOptimize']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/media/{uuid}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Where a media item is used */
    get: operations['getV1AdminMediaByUuidUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/navigation/menus': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List navigation menus */
    get: operations['getV1AdminNavigationMenus']
    put?: never
    /** Create a navigation menu */
    post: operations['postV1AdminNavigationMenus']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/navigation/menus/reorder': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Reorder navigation menus (full ordered set) */
    post: operations['postV1AdminNavigationMenusReorder']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/navigation/menus/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Menu editor payload: full unfiltered tree for a locale
     * @description Per entry item: target_status (published|unpublished|deleted|missing|routeless), target_title (the localized page title an empty label inherits) and target_url resolved FOR ?locale= (status is locale-sensitive). Includes lock_version.
     */
    get: operations['getV1AdminNavigationMenusBySlug']
    /** Rename a navigation menu */
    put: operations['putV1AdminNavigationMenusBySlug']
    post?: never
    /** Delete a navigation menu (and its items) */
    delete: operations['deleteV1AdminNavigationMenusBySlug']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/navigation/menus/{slug}/items': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Replace a menu tree atomically
     * @description Whole-tree PUT guarded by lock_version (the GET payload carries it); a stale version is a 409 — reload and retry.
     */
    put: operations['putV1AdminNavigationMenusBySlugItems']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/navigation/menus/{slug}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Where a menu is shown
     * @description The regions and entries whose Navigation blocks show the menu, for the delete warning. A theme template that names the menu is not listed.
     */
    get: operations['getV1AdminNavigationMenusBySlugUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/patterns': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List the section and page library
     * @description Ready-made sections and starter pages, as block trees without ids. A pattern that uses a block type this site has switched off is not listed. With the query `surface` and `target`, the layout editor's library for that layout instead: the surface's sections and templates built and validated for the target (a template with its Frame `settings`), then the sections saved for the surface; nothing for a target that cannot have a layout.
     */
    get: operations['getV1AdminPatterns']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/permissions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List all permissions
     * @description Retrieves a paginated list of permissions with optional filtering. Requires the `roles.view` permission.
     */
    get: operations['getV1AdminRbacPermissions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/permissions/batch-assign': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Grant a user direct permissions
     * @description Requires `users.edit`. Below the superuser, never yourself, only users below your own level, and only permissions you hold yourself.
     */
    post: operations['postV1AdminRbacPermissionsBatchassign']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/permissions/batch-revoke': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Revoke a user's direct permissions
     * @description Requires `users.edit`. Below the superuser, never yourself and only users below your own level.
     */
    post: operations['postV1AdminRbacPermissionsBatchrevoke']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/roles': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List all roles
     * @description Retrieves a paginated list of roles with optional filtering, or a hierarchical tree view when `tree=true`. Requires the `roles.view` permission.
     */
    get: operations['getV1AdminRbacRoles']
    put?: never
    /**
     * Create a role
     * @description Requires `roles.create`. Below the superuser, the level must be below your own and the parent a role you could change.
     */
    post: operations['postV1AdminRbacRoles']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/roles/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Update a role
     * @description Requires `roles.edit`. Below the superuser, only roles below your own level; the superuser role cannot be changed.
     */
    put: operations['putV1AdminRbacRolesByUuid']
    post?: never
    /**
     * Delete a role
     * @description Requires `roles.delete`. Below the superuser, only roles below your own level.
     */
    delete: operations['deleteV1AdminRbacRolesByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/roles/{uuid}/permissions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List role permissions
     * @description Retrieves the permission grants for a role. Requires the `roles.view` permission.
     */
    get: operations['getV1AdminRbacRolesByUuidPermissions']
    /**
     * Replace a role's permissions
     * @description Requires `roles.edit`. Below the superuser, only roles below your own level, and only permissions you hold yourself can be added.
     */
    put: operations['putV1AdminRbacRolesByUuidPermissions']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/users/{user_uuid}/permissions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get user direct permissions
     * @description Retrieves all permissions directly assigned to a user (not from roles). Requires the `users.view` permission.
     */
    get: operations['getV1AdminRbacUsersByUseruuidPermissions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/rbac/users/{user_uuid}/roles': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get user roles
     * @description Retrieves all roles assigned to a specific user. Requires the `users.view` permission.
     */
    get: operations['getV1AdminRbacUsersByUseruuidRoles']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/redirects/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Delete a redirect
     * @description Removes the manual redirect identified by `uuid`.
     */
    delete: operations['deleteV1AdminRedirectsByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/regions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List chrome regions
     * @description Every global region (header, footer) with its saved blocks, settings, allowed block palette and settings keys. Absent rows surface as empty lists so the editor always round-trips. Requires `content.view`.
     */
    get: operations['getV1AdminRegions']
    /**
     * Save the header and footer
     * @description Writes the posted regions in one serialized section: both regions' expected versions are checked (the unchanged one too), the complete candidate is validated, and every posted region is written or none is. From the stage it also advances the session baseline and clears the working copy on an exact revision pair. Requires `content.manage`.
     */
    put: operations['putV1AdminRegions']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/regions/preview/apply': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Apply the header & footer to a stage session
     * @description Validates both regions as a save would (and block ids across them), then accepts them into the session's working copy by compare-and-set. Never writes a region. Requires `content.manage`.
     */
    post: operations['postV1AdminRegionsPreviewApply']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/regions/preview/session': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Open a header & footer stage session
     * @description Mints a regions-stage preview token for a published page (the homepage by default), pins both saved regions and their versions as the session baseline, and returns them. Requires `content.view`.
     */
    post: operations['postV1AdminRegionsPreviewSession']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/regions/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Save a chrome region
     * @description Replaces the region's block list and settings. Blocks are validated against their block-type schemas AND the region's server-enforced palette (out-of-palette types 422 with dot paths); settings are a fixed vocabulary. Applies immediately and purges the render page cache. Requires `content.manage`.
     */
    put: operations['putV1AdminRegionsBySlug']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/layouts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List the layouts
     * @description Every page kind that can have a layout — for each content type, its single entry, its listing pages and each archived field's archive pages — with whether it has one (`custom`) or renders through the theme (`theme`), who saved it, and when a target cannot have one, why (`reason`) and the admin page that puts it right (`link`). `removable` says a row's pages are off the site, whatever its `state` — a `custom` one can be removed there; a row closed only because its blocks are not installed is still live and is not. A layout kept for pages no longer offered is listed too. `can_edit` says whether the caller may open the editor (`templates.manage`). Requires `content.view`.
     */
    get: operations['getV1AdminLayouts']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/layouts/preview/apply': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Apply a layout to its editing session
     * @description Validates the layout as a save would, then accepts it into the session's working copy by compare-and-set. Never writes a layout. Requires `templates.manage`.
     */
    post: operations['postV1AdminLayoutsPreviewApply']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/layouts/preview/session': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Open a layout editing session
     * @description Mints a layout preview token for a surface and target, pins the saved layout (or the starter when there is none) and its version as the session baseline, and picks the sample the stage renders it against: the one asked for, the newest published item, or a placeholder built in memory. The session names the surface's required blocks, its palette and its loops (each loop's card field and the blocks only a card holds), and the target's binding rules — its fields and their labels, what each field block can show and binds by default, and the content type's name — so the editor checks a section before it lands. A target whose pages are off the site opens only while it keeps a saved layout, to remove it: `closed` says why, and Save and apply refuse it. Requires `templates.manage`.
     */
    post: operations['postV1AdminLayoutsPreviewSession']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/layouts/{surface}/{target}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Save a layout
     * @description Writes the layout if its version is still the one the editor loaded, then installs it as the editing session's baseline, clears the session's working copy on the exact revision pair, and purges the pages it renders. Requires `templates.manage`.
     */
    put: operations['putV1AdminLayoutsBySurfaceByTarget']
    post?: never
    /**
     * Remove a layout
     * @description Removes the layout if its version is still the one the editor loaded: the pages it rendered return to the theme's template, and the editing session that removed it ends. Requires `templates.manage`.
     */
    delete: operations['deleteV1AdminLayoutsBySurfaceByTarget']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/layouts/{surface}/{target}/samples': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List a layout's samples
     * @description The published items a layout can be previewed against, newest first, up to 50, optionally filtered by `q`. Requires `templates.manage`.
     */
    get: operations['getV1AdminLayoutsBySurfaceByTargetSamples']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/style-schema': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * The style schema and the active theme vocabulary
     * @description The managed property table (paths, kinds, responsiveness, choices), the breakpoints, the advanced paths, the active theme's vocabulary values (with the configured brand colours, in order) and the workspace's palette: its limit, the brand colours in order with their states, removed colours by name, swatches, labels and whether the reader may manage it. Any style editor may read it: `content.edit`, `content.manage`, `templates.manage` or `styles.manage`.
     */
    get: operations['getV1AdminRenderStyleschema']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/templates': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List resolvable templates (filesystem + DB) for a theme */
    get: operations['getV1AdminRenderTemplates']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/templates/{path}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Current template source (DB override or filesystem) */
    get: operations['getV1AdminRenderTemplatesByPath']
    /** Save a template override (create or update; DB-only paths allowed) */
    put: operations['putV1AdminRenderTemplatesByPath']
    post?: never
    /** Delete the override (deactivate — history preserved), fall back to filesystem */
    delete: operations['deleteV1AdminRenderTemplatesByPath']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/templates/{path}/versions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Version history (newest first; survives delete) */
    get: operations['getV1AdminRenderTemplatesByPathVersions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/templates/{path}/versions/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** One version's source */
    get: operations['getV1AdminRenderTemplatesByPathVersionsByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/templates/{path}/versions/{uuid}/restore': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Restore a version (append-as-new-current; reactivates a deleted override) */
    post: operations['postV1AdminRenderTemplatesByPathVersionsByUuidRestore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/themes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List selectable themes (validator-accepted) and the active one */
    get: operations['getV1AdminRenderThemes']
    put?: never
    /** Clone a theme into a new app theme directory (themes/{name}) */
    post: operations['postV1AdminRenderThemes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/saved-sections': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Save a section
     * @description Saves one block — with everything inside it — to the Blocks tab's library. The block is validated as a page save would validate it and stored without ids. Body: `name` (required, up to 120 characters), `block`, and optionally `category` (default "Saved"), `description`, and where it belongs: `scope` `page` (the default), `region` with `region` `header` or `footer`, whose palette must take the block, or `layout` with its `surface` and the `target` of the layout it is saved from — checked against that layout's rules, its field blocks kept with the bindings they have there. Requires `templates.manage` for a layout's section, `content.manage` for any other.
     */
    post: operations['postV1AdminSavedsections']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/saved-sections/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Delete a saved section
     * @description Removes a saved section from the library. Pages and layouts that inserted it keep their copies. Requires `templates.manage` for a layout's section, `content.manage` for any other.
     */
    delete: operations['deleteV1AdminSavedsectionsById']
    options?: never
    head?: never
    /**
     * Rename a saved section
     * @description Changes a saved section's `name`, `category` or `description`. Requires `templates.manage` for a layout's section, `content.manage` for any other.
     */
    patch: operations['patchV1AdminSavedsectionsById']
    trace?: never
  }
  '/scheduled-tasks': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List scheduled tasks
     * @description The recurring jobs from config/schedule.php — name, cron schedule, computed next run, configured enabled state, handler, and queue — with each task's stable id, latest recorded success and failure, the error while it is failing, and the shell command that re-runs it. `id` and `rerun_command` are null for a task the scheduler does not run or that shares its id with another. When the outcomes can't be read the tasks are still listed, without them, and `outcomes_unavailable` is true. Requires `system.access`.
     */
    get: operations['getV1AdminScheduledtasks']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/scheduled-tasks/{name}/run': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Run a scheduled task now
     * @description Queues the task's handler onto its queue to run asynchronously (it does not run inline). Requires `system.access`.
     */
    post: operations['postV1AdminScheduledtasksByNameRun']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/seo/meta/{entryUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Read SEO meta overrides for an entry */
    get: operations['getV1AdminSeoMetaByEntryuuid']
    /** Upsert SEO meta overrides for an entry */
    put: operations['putV1AdminSeoMetaByEntryuuid']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/settings/accounts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get account settings
     * @description The allowlisted account-page inventory plus the current post-login/post-logout redirect overrides (null = no override, the fixed default applies). Requires `content.manage`.
     */
    get: operations['thalloAccountAdminSettingsShow']
    /**
     * Update account redirects
     * @description Persists the post-login/post-logout redirect overrides (a blank field clears that override). Each non-blank value must be a safe application-relative path. Requires `content.manage`.
     */
    put: operations['thalloAccountAdminSettingsUpdate']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/settings/general': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get general settings
     * @description Effective instance settings (site identity, default locale, delivery defaults, feature toggles): a settings override, else the config/.env default. Requires `content.manage`.
     */
    get: operations['getV1AdminSettingsGeneral']
    /**
     * Update general settings
     * @description Persists the submitted settings to settings (only supplied fields change). Applies on the next request — no restart. A theme that would hide content that visitors see is refused until `hide_blocks` confirms the complete list. Requires `content.manage`.
     */
    put: operations['putV1AdminSettingsGeneral']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/settings/payments': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get platform payment gateway settings (booleans for secrets — key material never returned)
     * @description Effective platform payment gateway configuration during the platform-payments-settings migration cutover: a stored platform value, else (only before the migration marker is written) an unmarked legacy value, else the config/.env default. Secret fields are reported as booleans only. Requires `tenancy.manage`.
     */
    get: operations['thalloSettingsPaymentsShow']
    /**
     * Update platform payment gateway settings (secrets are write-only: blank clears, absent keeps)
     * @description Field ABSENT leaves the stored value unchanged; `null` or a blank string clears it (forget — the config/env fallback then shows through); a non-blank string is validated and stored (secrets encrypted at rest). Every write lands in the unscoped platform system channel via PlatformPaymentSettingsStore only. Requires `tenancy.manage`.
     */
    put: operations['thalloSettingsPaymentsUpdate']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/style-classes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List style classes
     * @description Every class of the site, archived included, from one snapshot; `generation` names it.
     */
    get: operations['getV1AdminStyleclasses']
    put?: never
    /** Create a style class */
    post: operations['postV1AdminStyleclasses']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/style-classes/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** One style class */
    get: operations['getV1AdminStyleclassesById']
    put?: never
    post?: never
    /**
     * Archive a style class
     * @description Deletion archives the definition so old revisions still restore (spec §4.5). With `?unreferenced=1` a class nothing references is deleted outright — the editor uses it for a lift that could not preserve appearance; a referenced class answers 409 `STYLE_CLASS_REFERENCED`.
     */
    delete: operations['deleteV1AdminStyleclassesById']
    options?: never
    head?: never
    /**
     * Update a style class
     * @description `version` is the version the client loaded; a stale one is 409 `STYLE_CLASS_VERSION_CONFLICT` carrying `current_version`. Only the keys present change. Saving changes published pages immediately. A style that would hide a layout's required block — the product page's Product buy box — through a block holding it is refused (422, `style.visibility`).
     */
    patch: operations['patchV1AdminStyleclassesById']
    trace?: never
  }
  '/style-classes/{id}/jobs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Queue a detach-everywhere or remove-everywhere job
     * @description Locks the class until the job completes (spec §4.5): no edit and no new reference meanwhile. `detach` writes what the class contributed into every block and removes the reference; `remove` removes the reference only and changes how pages look.
     */
    post: operations['postV1AdminStyleclassesByIdJobs']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/style-classes/{id}/jobs/{job}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** One style class job */
    get: operations['getV1AdminStyleclassesByIdJobsByJob']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/style-classes/{id}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Where a style class is used
     * @description One reference per occurrence in one stored document across drafts, published entries, retained versions and regions (the published revision counted once); per property, active where the block has the capability and dormant elsewhere.
     */
    get: operations['getV1AdminStyleclassesByIdUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/ui-settings/roles/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * A role's admin menus and landing page
     * @description `menus` maps a sidebar item's path to `hidden` (or, for a user, `shown`, which beats their roles); `landing` is where signing in takes them, null for Home. Roles need `users.roles.manage`, users `users.edit`.
     */
    get: operations['getV1AdminUisettingsRolesByUuid']
    /**
     * Set a role's admin menus and landing page
     * @description Replaces the settings. `menus`: sidebar item path (`/…`) => `hidden`, or for a user `shown`. `landing`: an admin path, or null for Home. Nothing set clears them. Hiding a menu takes no permission away. Roles need `users.roles.manage`, users `users.edit`.
     */
    put: operations['putV1AdminUisettingsRolesByUuid']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/ui-settings/users/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * A user's admin menus and landing page
     * @description `menus` maps a sidebar item's path to `hidden` (or, for a user, `shown`, which beats their roles); `landing` is where signing in takes them, null for Home. Roles need `users.roles.manage`, users `users.edit`.
     */
    get: operations['getV1AdminUisettingsUsersByUuid']
    /**
     * Set a user's admin menus and landing page
     * @description Replaces the settings. `menus`: sidebar item path (`/…`) => `hidden`, or for a user `shown`. `landing`: an admin path, or null for Home. Nothing set clears them. Hiding a menu takes no permission away. Roles need `users.roles.manage`, users `users.edit`.
     */
    put: operations['putV1AdminUisettingsUsersByUuid']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/update-status': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Update status
     * @description The installed glueful/thallo-core version, the newest published version this install may move to (from the daily Packagist check), and the release notes link. Read-only, for any signed-in admin user. The upgrade is `composer update glueful/thallo-core -W && php glueful thallo:provision`, then `queue:restart`.
     */
    get: operations['getV1AdminUpdatestatus']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/update-status/check': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Check for updates now
     * @description Asks Packagist now, without waiting for the daily check, and answers the update status. `failedAt` is set when Packagist could not be reached; the previous result stands. A development checkout, or an install with the check turned off, is never checked. Requires the system.access permission.
     */
    post: operations['postV1AdminUpdatestatusCheck']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/users': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Create a user
     * @description Creates an active account with an admin-set password and marks the email verified (admin-created accounts are trusted, so the user can sign in immediately). `username` and `email` must be unique. Optionally assign roles by passing `role_slugs` (applied via the RBAC layer after the account is created). Requires the `users.create` permission.
     */
    post: operations['postV1AdminUsers']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/users/assignable-roles': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List assignable roles */
    get: operations['getV1AdminUsersAssignableroles']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/users/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Delete a user
     * @description Soft-deletes the user (sets `deleted_at`), so the account drops out of the user list/reads and loses access while the row is preserved for restore/audit. You cannot delete your own account. Requires the `users.delete` permission.
     */
    delete: operations['deleteV1AdminUsersByUuid']
    options?: never
    head?: never
    /**
     * Update a user
     * @description Partial update — only the supplied fields change (`username`, `email`, `status`, `first_name`, `last_name`, `role_slugs`). `username`/`email` must remain unique. `role_slugs` is optional: omit it to leave roles untouched, or send the full desired set (even `[]`) to replace them. Password is not editable here (it has its own reset flow). Requires the `users.edit` permission.
     */
    patch: operations['patchV1AdminUsersByUuid']
    trace?: never
  }
  '/webhooks/deliveries': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List webhook deliveries
     * @description Paginated delivery log. Optional `status` (pending|delivered|failed|retrying), `subscription` (UUID) filters, plus `page` and `per_page` (max 100). With workspaces on, a caller without `tenancy.manage` sees only deliveries of the webhooks of the workspace they are working in. Needs `webhooks.view`.
     */
    get: operations['getV1AdminWebhooksDeliveries']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/deliveries/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get a webhook delivery
     * @description A single delivery including its request payload and the endpoint response body. Needs `webhooks.view`.
     */
    get: operations['getV1AdminWebhooksDeliveriesById']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/deliveries/{id}/retry': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Retry a webhook delivery
     * @description Re-queues a failed or retrying delivery for another attempt. Needs `webhooks.manage`.
     */
    post: operations['postV1AdminWebhooksDeliveriesByIdRetry']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/subscriptions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List webhook subscriptions
     * @description Paginated. Optional `active=true`; `workspace`: empty for every subscription, `none` for unbound ones (all workspaces), or a workspace uuid for the subscriptions bound to it. Rows bound to a workspace carry `workspace` {uuid, name, status}. With workspaces on, a caller without `tenancy.manage` sees only the webhooks of the workspace they are working in. Needs `webhooks.view`.
     */
    get: operations['getV1AdminWebhooksSubscriptions']
    put?: never
    /**
     * Create a webhook subscription
     * @description Body: `url`, `events` (non-empty), optional `metadata`, optional `workspace_uuid`. Without a workspace the subscription receives matching events from every workspace; with one, only events raised in it, and needs `tenancy.manage`. The workspace can never be changed. A raw `binding` is refused. The signing `secret` is returned once. With workspaces on, a caller without `tenancy.manage` always creates the webhook for the workspace they are working in. Needs `webhooks.manage`.
     */
    post: operations['postV1AdminWebhooksSubscriptions']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/subscriptions/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a webhook subscription */
    get: operations['getV1AdminWebhooksSubscriptionsById']
    put?: never
    post?: never
    /**
     * Delete a webhook subscription
     * @description Needs `webhooks.manage`.
     */
    delete: operations['deleteV1AdminWebhooksSubscriptionsById']
    options?: never
    head?: never
    /**
     * Update a webhook subscription
     * @description Partial update. Body may include `url`, `events` (non-empty array), `is_active`, `metadata`; only supplied fields change. `binding` is immutable: a body that includes it is refused (create a new subscription for a new owner). Needs `webhooks.manage`.
     */
    patch: operations['patchV1AdminWebhooksSubscriptionsById']
    trace?: never
  }
  '/webhooks/subscriptions/{id}/rotate-secret': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Rotate a subscription secret
     * @description Generates a new signing secret and returns it once. Existing signatures using the old secret stop verifying. Needs `webhooks.manage`.
     */
    post: operations['postV1AdminWebhooksSubscriptionsByIdRotatesecret']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/subscriptions/{id}/stats': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get subscription delivery stats
     * @description Delivery counts and success rate over a window. Optional `days` query (default 30). Needs `webhooks.view`.
     */
    get: operations['getV1AdminWebhooksSubscriptionsByIdStats']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/webhooks/subscriptions/{id}/test': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Send a test webhook
     * @description Delivers a signed `webhook.test` event to the subscription URL synchronously and returns the endpoint response. Needs `webhooks.manage`.
     */
    post: operations['postV1AdminWebhooksSubscriptionsByIdTest']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/entries/{uuid}/{locale}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Review state + history for an entry/locale */
    get: operations['getV1AdminWorkflowEntriesByUuidByLocale']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/entries/{uuid}/{locale}/approve': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Approve a submission */
    post: operations['postV1AdminWorkflowEntriesByUuidByLocaleApprove']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/entries/{uuid}/{locale}/request-changes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Request changes on a submission */
    post: operations['postV1AdminWorkflowEntriesByUuidByLocaleRequestchanges']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/entries/{uuid}/{locale}/submit': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Submit a draft for review */
    post: operations['postV1AdminWorkflowEntriesByUuidByLocaleSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/entries/{uuid}/{locale}/withdraw': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Withdraw a submission */
    post: operations['postV1AdminWorkflowEntriesByUuidByLocaleWithdraw']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/workflow/queue': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Review queue (in_review submissions) */
    get: operations['getV1AdminWorkflowQueue']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/render/appearance-fingerprint': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * What a stage render's head depends on
     * @description The active theme, the saved appearance and the fonts stylesheet, as one opaque value — the `appearance_fingerprint` a stage render carries. An open stage compares the two to know that a change made elsewhere needs a reload. Computed as a stage render does, from saved appearance: a preview token's overrides never apply. Requires `content.edit`, `content.manage` or `templates.manage`.
     */
    get: operations['getV1AdminRenderAppearancefingerprint']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List typefaces
     * @description The typefaces an editor can choose: the built-ins, then the workspace's uploaded families (removed ones flagged) with the faces read from their files, and the active theme's own face, and whether the reader may manage the library (`can_manage`). No usage. Requires any of `content.edit`, `content.manage`, `templates.manage` or `styles.manage`.
     */
    get: operations['getV1AdminFonts']
    put?: never
    /**
     * Add a family
     * @description A family from one or more media library `.woff2` files, each read for its weight, style and weight range. Requires `content.manage`.
     */
    post: operations['postV1AdminFonts']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Remove a family
     * @description The soft delete: the family leaves the pickers and the stylesheet; its files stay protected, so Restore brings it back whole. Requires `content.manage`.
     */
    delete: operations['deleteV1AdminFontsById']
    options?: never
    head?: never
    /** Rename a family or change its fallback */
    patch: operations['patchV1AdminFontsById']
    trace?: never
  }
  '/fonts/{id}/faces': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Add a file to a family */
    post: operations['postV1AdminFontsByIdFaces']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}/faces/{blob_uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Remove a file from a family */
    delete: operations['deleteV1AdminFontsByIdFacesByBlobuuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}/permanent': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Delete a removed family permanently
     * @description Releases its files to the media library; what still names it renders as unknown. Requires `content.manage`.
     */
    delete: operations['deleteV1AdminFontsByIdPermanent']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}/read-again': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Read a family's files again
     * @description Replaces what was stored about each face with what its file says now; a face the upgrade could not read becomes known. Requires `content.manage`.
     */
    post: operations['postV1AdminFontsByIdReadagain']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}/restore': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Restore a removed family */
    post: operations['postV1AdminFontsByIdRestore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/{id}/usage': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Where a typeface is used
     * @description Every page draft and publication, header and footer, layout, saved section, style class and Appearance assignment that names the typeface. Requires `content.manage`.
     */
    get: operations['getV1AdminFontsByIdUsage']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/fonts/usage-counts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * How often each typeface is used
     * @description For every uploaded family, current or removed, the number of places that name it — the places GET /fonts/{id}/usage lists — from one scan. Requires `content.manage`.
     */
    get: operations['getV1AdminFontsUsagecounts']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/updates/preflight': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Update preflight
     * @description Whether updating from the admin can run now, the version it would install, and every reason it cannot. Requires the system.config permission.
     */
    get: operations['getV1AdminUpdatesPreflight']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/updates': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Start an update
     * @description Files a request for the update runner to install `target`, the version the dialog showed. Answers 202 with the operation id and a one-time token for the /_update page; 409 with the reasons when preflight is not ready or an update is already open, and 409 `target_changed` when preflight now offers another version. Requires the system.config permission.
     */
    post: operations['postV1AdminUpdates']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/updates/current': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /**
     * Cancel a requested update
     * @description Cancels an update the runner has not claimed yet; 409 once it has. Requires the system.config permission.
     */
    delete: operations['deleteV1AdminUpdatesCurrent']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Documentation from GitHub
     * @description The docs source, the run holding the slot, the last sync that landed, the ten most recent runs, and whether the repo has moved since. Requires `import_export.view`.
     */
    get: operations['getV1AdminDocssync']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync/run': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Sync now, or Preview
     * @description `mode`: `commit` (Sync now) or `dry_run` (Preview). Takes the site's single slot and queues the sync on the import-export queue.
     */
    post: operations['postV1AdminDocssyncRun']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync/runs/{run}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** A docs sync run and its pages */
    get: operations['getV1AdminDocssyncRunsByRun']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync/runs/{run}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Cancel a docs sync run */
    post: operations['postV1AdminDocssyncRunsByRunCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync/runs/{run}/release': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Release a docs sync run that stopped reporting in */
    post: operations['postV1AdminDocssyncRunsByRunRelease']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/docs-sync/source': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /**
     * Save the docs source
     * @description Checks the source against GitHub (a public repo; a version tag or the branch) and saves it as a new revision. Refused while a sync runs. Requires `content.manage` and `import_export.run_import`.
     */
    put: operations['putV1AdminDocssyncSource']
    post?: never
    /** Remove the docs source */
    delete: operations['deleteV1AdminDocssyncSource']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
}
export type webhooks = Record<string, never>
export interface components {
  schemas: {
    PaginationMeta: {
      /** @example 1 */
      current_page: number
      /** @example 25 */
      per_page: number
      /** @example 137 */
      total: number
      /** @example 6 */
      total_pages: number
      /** @example 1 */
      from?: number
      /** @example 25 */
      to?: number
      /** @example true */
      has_next_page?: boolean
      /** @example false */
      has_previous_page?: boolean
    }
    PaginationLinks: {
      /**
       * Format: uri
       * @example /api/users?page=1
       */
      first?: string
      /**
       * Format: uri
       * @example /api/users?page=6
       */
      last?: string
      /** Format: uri */
      prev?: string | null
      /** Format: uri */
      next?: string | null
    }
    SuccessResponse: {
      /** @example true */
      success: boolean
      /** @example Operation completed successfully */
      message: string
      data?: {
        [key: string]: unknown
      }
    }
    Error: {
      /**
       * @default false
       * @example false
       */
      success: boolean
      message: string
      data: {
        [key: string]: unknown
      }
    }
    ErrorResponse: {
      /** @example false */
      success: boolean
      /** @example Resource not found */
      message: string
      error: {
        /** @example 404 */
        code: number
        /**
         * @example NOT_FOUND
         * @enum {string}
         */
        error_code:
          | 'BAD_REQUEST'
          | 'UNAUTHORIZED'
          | 'FORBIDDEN'
          | 'NOT_FOUND'
          | 'METHOD_NOT_ALLOWED'
          | 'CONFLICT'
          | 'UNPROCESSABLE_ENTITY'
          | 'TOO_MANY_REQUESTS'
          | 'INTERNAL_SERVER_ERROR'
          | 'SERVICE_UNAVAILABLE'
          | 'GATEWAY_TIMEOUT'
        /**
         * Format: date-time
         * @description ISO 8601 datetime when the error occurred.
         */
        timestamp: string
        /**
         * @description Correlation identifier for tracing this request in logs.
         * @example req_abc123
         */
        request_id: string
      }
    }
    WebhookEnvelope: {
      /** @example wh_evt_abc123 */
      id: string
      /** @example user.created */
      event: string
      /** Format: date-time */
      created_at: string
      data: Record<string, never>
    }
    ValidationErrorResponse: {
      /** @example false */
      success: boolean
      /** @example Validation failed */
      message: string
      errors: {
        [key: string]: string[]
      }
    }
    LoginRequest: {
      /** @description Username or email */
      username: string
      /**
       * Format: password
       * @description User password
       */
      password: string
      /**
       * @description Keep user logged in
       * @default false
       */
      remember_me: boolean
    }
    LoginResponse: {
      success?: boolean
      message?: string
      data?: {
        /** @description JWT access token */
        access_token?: string
        /** @description JWT refresh token */
        refresh_token?: string
        /** @example Bearer */
        token_type?: string
        /** @description Token expiration time in seconds */
        expires_in?: number
        user?: {
          /** @description User unique identifier */
          id?: string
          /**
           * Format: email
           * @description Email address
           */
          email?: string
          /** @description Email verification status */
          email_verified?: boolean
          /** @description Username */
          username?: string
          /** @description Full name */
          name?: string
          /** @description First name */
          given_name?: string
          /** @description Last name */
          family_name?: string
          /** @description Profile image URL */
          picture?: string
          /** @description User locale (e.g., en-US) */
          locale?: string
          /** @description Last update timestamp (Unix epoch) */
          updated_at?: number
        }
      }
    }
    RefreshTokenRequest: {
      /** @description The refresh token to exchange for new tokens */
      refresh_token: string
    }
    User: {
      /**
       * Format: uuid
       * @description Unique user identifier
       */
      uuid?: string
      /** @description User username */
      username?: string
      /**
       * Format: email
       * @description User email address
       */
      email?: string
      /**
       * @description User account status
       * @enum {string}
       */
      status?: 'active' | 'inactive' | 'suspended'
      /**
       * Format: date-time
       * @description Account creation timestamp
       */
      created_at?: string
      /**
       * Format: date-time
       * @description Last update timestamp
       */
      updated_at?: string
    }
    CreateUserRequest: {
      /** @description Unique username */
      username: string
      /**
       * Format: email
       * @description User email address
       */
      email: string
      /**
       * Format: password
       * @description User password
       */
      password: string
    }
    UpdateUserRequest: {
      /**
       * Format: email
       * @description New email address
       */
      email?: string
      /**
       * @description New account status
       * @enum {string}
       */
      status?: 'active' | 'inactive' | 'suspended'
    }
    HealthCheckResponse: {
      /**
       * @description Overall system health status
       * @enum {string}
       */
      status?: 'healthy' | 'unhealthy'
      /**
       * Format: date-time
       * @description Health check timestamp
       */
      timestamp?: string
      services?: {
        database?: components['schemas']['ServiceHealth']
        cache?: components['schemas']['ServiceHealth']
        queue?: components['schemas']['ServiceHealth']
      }
    }
    ServiceHealth: {
      /**
       * @description Service availability status
       * @enum {string}
       */
      status?: 'up' | 'down'
      /** @description Response time in milliseconds */
      latency?: number
      /** @description Additional status information */
      message?: string
    }
    Extension: {
      /** @description Extension name */
      name?: string
      /** @description Extension version */
      version?: string
      /**
       * @description Extension status
       * @enum {string}
       */
      status?: 'enabled' | 'disabled'
      /**
       * @description Extension type
       * @enum {string}
       */
      type?: 'core' | 'optional'
      /** @description Extension description */
      description?: string
      /** @description Required dependencies */
      dependencies?: string[]
    }
    ExtensionListResponse: {
      success?: boolean
      data?: components['schemas']['Extension'][]
    }
    Notification: {
      /** @description Notification ID */
      id?: number
      /** @description Notification type */
      type?: string
      /** @description Type of entity being notified */
      notifiable_type?: string
      /** @description ID of entity being notified */
      notifiable_id?: string
      /** @description Notification payload */
      data?: Record<string, never>
      /**
       * Format: date-time
       * @description When notification was read
       */
      read_at?: string | null
      /**
       * Format: date-time
       * @description When notification was created
       */
      created_at?: string
    }
    NotificationListResponse: {
      success?: boolean
      data?: components['schemas']['Notification'][]
      meta?: components['schemas']['PaginationMeta']
    }
    FileUploadRequest: {
      /**
       * Format: binary
       * @description The file to upload
       */
      file: string
    }
    FileUploadResponse: {
      success?: boolean
      data?: {
        /** @description Uploaded file name */
        filename?: string
        /** @description File size in bytes */
        size?: number
        /** @description File MIME type */
        mime_type?: string
        /** @description File access URL */
        url?: string
      }
    }
  }
  responses: never
  parameters: never
  requestBodies: never
  headers: never
  pathItems: never
}
export type $defs = Record<string, never>
export interface operations {
  getV1AdminAccount: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The account. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Not signed in. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminAccount: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "first_name": "Jane",
         *       "last_name": "Doe",
         *       "photo_url": "example"
         *     }
         */
        'application/json': {
          first_name?: string | null
          last_name?: string | null
          photo_url?: string | null
        }
      }
    }
    responses: {
      /** @description Updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Not signed in. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A photo that is not a site path or a web address. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminAccountPassword: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "current_password": "example",
         *       "password": "example"
         *     }
         */
        'application/json': {
          current_password?: string
          password?: string
        }
      }
    }
    responses: {
      /** @description Changed; other sessions signed out. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Not signed in. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A wrong current password, or a new one too short. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Too Many Requests. */
      429: {
        headers: {
          /** @description Seconds to wait before retrying. */
          'Retry-After'?: number
          /** @description Request quota for the current window. */
          'X-RateLimit-Limit'?: number
          /** @description Requests remaining in the current window. */
          'X-RateLimit-Remaining'?: number
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAnalyticsBreakdown: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAnalyticsSeries: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAnalyticsSummary: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminApikeys: {
    parameters: {
      query?: {
        /** @description Filter by status (active|expired|revoked). */
        status?: 'active' | 'expired' | 'revoked'
        /** @description Case-insensitive substring filter on the key name. */
        q?: string
        /** @description Page number (default 1). */
        page?: number
        /** @description Items per page (default 30, max 100). */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description API key page. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              api_keys?: unknown[]
              total?: number
              current_page?: number
              per_page?: number
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid query params. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminApikeys: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "scopes": "example",
         *       "allowed_ips": "example",
         *       "expires_at": "example",
         *       "tenant_uuid": "example"
         *     }
         */
        'application/json': {
          name: string
          scopes?: unknown[]
          allowed_ips?: unknown[]
          expires_at?: string | null
          tenant_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Created key + one-time plaintext. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              api_key?: {
                uuid?: string
                name?: string
                key_prefix?: string
                owner_uuid?: string
                owner_label?: string | null
                tenant_uuid?: string | null
                tenant_name?: string | null
                tenant_pending?: boolean
                scopes?: unknown[]
                allowed_ips?: unknown[]
                status?: string
                is_rotated?: boolean
                expires_at?: string | null
                revoked_at?: string | null
                created_at?: string | null
              }
              plain?: string
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminApikeysByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description API key. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              api_key?: {
                uuid?: string
                name?: string
                key_prefix?: string
                owner_uuid?: string
                owner_label?: string | null
                tenant_uuid?: string | null
                tenant_name?: string | null
                tenant_pending?: boolean
                scopes?: unknown[]
                allowed_ips?: unknown[]
                status?: string
                is_rotated?: boolean
                expires_at?: string | null
                revoked_at?: string | null
                created_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such key. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminApikeysByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Revoked. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such key. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminApikeysByUuidRotate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "grace_hours": "example"
         *     }
         */
        'application/json': {
          grace_hours?: number | null
        }
      }
    }
    responses: {
      /** @description New key + one-time plaintext + old key expiry. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              api_key?: {
                uuid?: string
                name?: string
                key_prefix?: string
                owner_uuid?: string
                owner_label?: string | null
                tenant_uuid?: string | null
                tenant_name?: string | null
                tenant_pending?: boolean
                scopes?: unknown[]
                allowed_ips?: unknown[]
                status?: string
                is_rotated?: boolean
                expires_at?: string | null
                revoked_at?: string | null
                created_at?: string | null
              }
              plain?: string
              old_expires_at?: string
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such key. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Key is revoked. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminApikeysByUuidScopes: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "scopes": "example"
         *     }
         */
        'application/json': {
          scopes?: unknown[]
        }
      }
    }
    responses: {
      /** @description Updated key. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              api_key?: {
                uuid?: string
                name?: string
                key_prefix?: string
                owner_uuid?: string
                owner_label?: string | null
                tenant_uuid?: string | null
                tenant_name?: string | null
                tenant_pending?: boolean
                scopes?: unknown[]
                allowed_ips?: unknown[]
                status?: string
                is_rotated?: boolean
                expires_at?: string | null
                revoked_at?: string | null
                created_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such key. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminAppearancePaletteBrandById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Cleared; the style schema's palette block and the stored brand colour list this Clear wrote (`brand_colors`). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description In use (`usage`), part of a running replacement (`conflict`), or already cleared (`conflict`). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminAppearancePaletteBrandByIdReplace: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "to": "example",
         *       "contrast_to": "example"
         *     }
         */
        'application/json': {
          /** @description A colour token (`color.accent`, `color.brand-2`, …). */
          to: string
          /** @description Where the slot's text colour goes. */
          contrast_to?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The job, started. */
      202: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Part of a running replacement, or not configured. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A destination the rules refuse; or contrast_to is required. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAppearancePaletteBrandByIdUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The usage. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAppearancePaletteJobs: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The jobs. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAppearancePaletteJobsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The job. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such job. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminAppearancePaletteJobsByIdCancel: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Cancelled. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Already finished. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminAppearancePaletteJobsByIdResume: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Resumed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not failed or interrupted. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminAppearancePalettePreview: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "theme_accent": "example",
         *       "theme_neutral": "example",
         *       "theme_background": "example",
         *       "palette": "example"
         *     }
         */
        'application/json': {
          /** @description An accent family, or a hex like #0a7c66. */
          theme_accent?: string | null
          /** @description A neutral family, or `custom`. */
          theme_neutral?: string | null
          /** @description The page ground (`plain`, `tinted`, …). */
          theme_background?: string | null
          /** @description `neutral_custom` (six hex colours), `dark_base` (a neutral */
          palette?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Rows, swatches and values. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description An unknown accent, neutral or ground, or an invalid palette. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminAppearancePaletteReplacements: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The batch. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The range reaches below pruned history; reload the editor. */
      410: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminBlocktypes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description All block types, active first. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_types?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminBlocktypes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "label": "example",
         *       "icon": "example",
         *       "category": "example",
         *       "description": "A short description.",
         *       "schema": "example",
         *       "style_capabilities": "example"
         *     }
         */
        'application/json': {
          /** @description Unique lowercase block-type slug (also the template name). */
          slug: string
          label: string
          /** @description Lucide icon name shown in the block picker. */
          icon?: string | null
          /** @description Free-form picker grouping ("Layout", "Content", …); presentation only. */
          category?: string | null
          description?: string | null
          schema?: {
            name?: string
            type?: string
            required?: boolean | null
            localized?: boolean | null
            filterable?: boolean | null
            filter_type?: string | null
            enum?: string[]
            format?: string | null
            reference_type?: string | null
            multiple?: boolean | null
            max_items?: number | null
            reference_slug_field?: string | null
            /** @description Block-type allowlist for a `blocks` field (picker-only unless enforce_block_types). */
            block_types?: string[]
            /** @description Opt-in hard server-side enforcement of `block_types`; default false. */
            enforce_block_types?: boolean
            /** @description Anchored regex body a string/text value must fully match. */
            pattern?: string | null
            /** @description Inclusive lower bound for a `number` field (ints coerce). */
            min?: number | null
            /** @description Inclusive upper bound for a `number` field (ints coerce). */
            max?: number | null
            /** @description What the entry form calls the field (80 characters at most). */
            label?: string | null
            /** @description Used when a required block field has no value. Omit for no default. */
            default?: string | number | boolean
          }[]
          /** @description The setting groups the block supports (its Style and Layout tabs), */
          style_capabilities?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Block type created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_type?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Duplicate slug or invalid block schema (no nested blocks/localized/filterable fields). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminBlocktypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The block type with its schema. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_type?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminBlocktypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Block type deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description In use by current content, or a migration is active. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminBlocktypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "label": "example",
         *       "icon": "example",
         *       "category": "example",
         *       "description": "A short description.",
         *       "schema": "example",
         *       "style_capabilities": "example"
         *     }
         */
        'application/json': {
          label: string
          /** @description Lucide icon name shown in the block picker. */
          icon?: string | null
          /** @description Free-form picker grouping ("Layout", "Content", …); presentation only. */
          category?: string | null
          description?: string | null
          schema?: {
            name?: string
            type?: string
            required?: boolean | null
            localized?: boolean | null
            filterable?: boolean | null
            filter_type?: string | null
            enum?: string[]
            format?: string | null
            reference_type?: string | null
            multiple?: boolean | null
            max_items?: number | null
            reference_slug_field?: string | null
            /** @description Block-type allowlist for a `blocks` field (picker-only unless enforce_block_types). */
            block_types?: string[]
            /** @description Opt-in hard server-side enforcement of `block_types`; default false. */
            enforce_block_types?: boolean
            /** @description Anchored regex body a string/text value must fully match. */
            pattern?: string | null
            /** @description Inclusive lower bound for a `number` field (ints coerce). */
            min?: number | null
            /** @description Inclusive upper bound for a `number` field (ints coerce). */
            max?: number | null
            /** @description What the entry form calls the field (80 characters at most). */
            label?: string | null
            /** @description Used when a required block field has no value. Omit for no default. */
            default?: string | number | boolean
          }[]
          /** @description The setting groups the block supports (its Style and Layout tabs), */
          style_capabilities?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_type?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid block schema (no nested blocks/localized/filterable fields). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminBlocktypesBySlugActivate: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Active — back in the block picker. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_type?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminBlocktypesBySlugDeactivate: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Inactive — hidden from the picker. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block_type?: {
                uuid?: string
                slug?: string
                label?: string
                icon?: string | null
                category?: string | null
                description?: string | null
                active?: boolean
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                /** @description Style capability paths or groups (visual builder §1.7); null = none. */
                style_capabilities?: unknown[] | null
                /** @description Named style targets and the capability → target map. */
                style_targets?: unknown[] | null
                /** @description Rendering hints: `renders_children_inline`. */
                flags?: boolean[] | null
                /** @description Starter content for a freshly inserted block. */
                starter_content?: unknown[] | null
                /** @description What the block (`block`) and each part (`parts`) offer, expanded, in schema order. */
                style_paths?: unknown[] | null
                /** @description The targets and parts the active theme's template can give custom lengths to. */
                custom_targets?: unknown[]
                /** @description The ones its template draws the older way, where Custom is shown disabled. */
                custom_unsupported?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminBlocktypesBySlugInstance: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The block and its starter content. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              block?: {
                type?: string
                /** @description Every blocks field `[]`, every enum field its first option. */
                data?: unknown[]
                /** @description Empty on a fresh block. */
                settings?: unknown[]
              }
              /** @description The type's starter content, to merge over `block.data`. */
              starter?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The type is inactive. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminBlocktypesBySlugMigrations: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Schema migrations for the block type. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No block type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminBlocktypesBySlugMigrations: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "ops": "example"
         *     }
         */
        'application/json': {
          ops: unknown[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Migration started; poll the returned migration row for progress. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No block type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A migration is already active. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid migration operations. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminBlocktypesBySlugMigrationsByMigrationuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
        migrationUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The migration row with progress counters and failure report. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such migration. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminBlocktypesBySlugUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Usage counts per content type with samples, counts of `layouts`, `regions` and `saved_sections`, the `total`, and allowlist appearances. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCache: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Cache status. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              cache?: {
                driver?: string
                prefix?: string
                tags_enabled?: boolean
                key_count?: number
                stats?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCacheClear: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "content_type": "example"
         *     }
         */
        'application/json': {
          content_type?: string | null
        }
      }
    }
    responses: {
      /** @description Cleared; returns fresh status. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              cache?: {
                driver?: string
                prefix?: string
                tags_enabled?: boolean
                key_count?: number
                stats?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCapabilities: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Enabled capabilities. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              capabilities?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCapabilitiesManage: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description All registered capabilities with management state. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminCapabilitiesById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "enabled": true
         *     }
         */
        'application/json': {
          enabled: boolean
        }
      }
    }
    responses: {
      /** @description Requested state persisted (read back before reporting). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such registered capability. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Enable refused: the owning engine cannot back it. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCapabilitiesByIdActivation: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The activation record, and whether to continue. */
      202: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not a feature that turns on through activation. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Another request is running this activation (`in_progress`). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCapabilitiesByIdActivation: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The superseded activation record. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not a feature that turns on through activation. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description That generation is no longer current (`superseded`); nothing changed. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCapabilitiesByIdActivationContinue: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "generation": 50
         *     }
         */
        'application/json': {
          generation: number
        }
      }
    }
    responses: {
      /** @description The activation record, and whether to continue again. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not a feature that turns on through activation. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A newer decision exists (`superseded`), or it is running (`in_progress`). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContentlossBySearch: {
    parameters: {
      query?: {
        /** @description The first row, from 0. Default 0. */
        offset?: number
        /** @description How many rows, 1 to 200. Default 50. */
        limit?: number
      }
      header?: never
      path: {
        search: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The search, and those rows. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              loss?: {
                /** @description The search: to go on with, or to confirm as `hide_blocks`. */
                search?: string
                complete?: boolean
                /** @description 0 to 100; 100 only when it is complete. */
                progress?: number
                /** @description Whether visitors see any of it, so that somebody has to confirm it. */
                asks?: boolean
                /** @description Every block type that would not be shown any more: slug => label. */
                blocks?: Record<string, never>
                totals?: {
                  /** @description Those that visitors see, or will when a schedule publishes them. */
                  seen?: number
                  /** @description Drafts that no schedule publishes. */
                  drafts?: number
                  saved_sections?: number
                }
                rows?: {
                  /** @description The name of the workspace it is in; null where that is the one of this request. */
                  workspace?: string | null
                  /** @description One of entry_published, entry_draft, layout, region, saved_section. */
                  source?: string
                  /** @description An entry's uuid, `surface:target` of a layout, a region's slug, or a section's id. */
                  id?: string
                  /** @description Null where the place is the same for every language. */
                  locale?: string | null
                  /** @description The labels of the blocks that it would lose. */
                  blocks?: string[]
                  seen?: boolean
                  /** @description When a schedule publishes this draft, in UTC; else null. */
                  scheduled_for?: string | null
                  /** @description Null for a saved section that is gone by now. */
                  title?: string | null
                  /** @description Its path in the admin; null for a saved section, an entry that is gone, another workspace. */
                  link?: string | null
                }[]
                /** @description How many of all the places have no row here, because you may not view content there. */
                rows_hidden?: number
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such search: unknown, another user's, or more than an hour old. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The server has to be put right first, and the message says how: the migrations of an update have not run, or PHP has too little memory for the list. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminContentlossBySearchContinue: {
    parameters: {
      query?: never
      header?: never
      path: {
        search: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description What it has found so far. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              loss?: {
                /** @description The search: to go on with, or to confirm as `hide_blocks`. */
                search?: string
                complete?: boolean
                /** @description 0 to 100; 100 only when it is complete. */
                progress?: number
                /** @description Whether visitors see any of it, so that somebody has to confirm it. */
                asks?: boolean
                /** @description Every block type that would not be shown any more: slug => label. */
                blocks?: Record<string, never>
                totals?: {
                  /** @description Those that visitors see, or will when a schedule publishes them. */
                  seen?: number
                  /** @description Drafts that no schedule publishes. */
                  drafts?: number
                  saved_sections?: number
                }
                rows?: {
                  /** @description The name of the workspace it is in; null where that is the one of this request. */
                  workspace?: string | null
                  /** @description One of entry_published, entry_draft, layout, region, saved_section. */
                  source?: string
                  /** @description An entry's uuid, `surface:target` of a layout, a region's slug, or a section's id. */
                  id?: string
                  /** @description Null where the place is the same for every language. */
                  locale?: string | null
                  /** @description The labels of the blocks that it would lose. */
                  blocks?: string[]
                  seen?: boolean
                  /** @description When a schedule publishes this draft, in UTC; else null. */
                  scheduled_for?: string | null
                  /** @description Null for a saved section that is gone by now. */
                  title?: string | null
                  /** @description Its path in the admin; null for a saved section, an entry that is gone, another workspace. */
                  link?: string | null
                }[]
                /** @description How many of all the places have no row here, because you may not view content there. */
                rows_hidden?: number
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such search: unknown, another user's, or more than an hour old. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The server has to be put right first, and the message says how: the migrations of an update have not run, or PHP has too little memory for the list. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCollections: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description All collections with their schema. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCollections: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "label": "example",
         *       "fields": "example",
         *       "access": "example",
         *       "field_order": "example"
         *     }
         */
        'application/json': {
          name: string
          label?: string | null
          fields?: {
            name?: string
            type?: string
            settings?: unknown[]
          }[]
          access?: unknown[]
          field_order?: unknown[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Collection created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCollectionsByName: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The collection and its schema. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCollectionsByName: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Collection deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminCollectionsByNameAccess: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "read": "example",
         *       "write": "example",
         *       "delete": "example"
         *     }
         */
        'application/json': {
          read?: string | null
          write?: string | null
          delete?: string | null
        }
      }
    }
    responses: {
      /** @description Access policy updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminCollectionsByNameFieldorder: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "field_order": "example"
         *     }
         */
        'application/json': {
          field_order?: unknown[]
        }
      }
    }
    responses: {
      /** @description Field order updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCollectionsByNameFields: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "type": "example",
         *       "settings": "example"
         *     }
         */
        'application/json': {
          name: string
          type: string
          settings?: unknown[]
        }
      }
    }
    responses: {
      /** @description Field added. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCollectionsByNameFieldsByField: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
        field: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Field dropped. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCollectionsByNameIndexes: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "field": "example",
         *       "unique": true
         *     }
         */
        'application/json': {
          field: string
          unique?: boolean
        }
      }
    }
    responses: {
      /** @description Index added. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCollectionsByNameIndexesByField: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
        field: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Index removed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCollectionsByNameRows: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Paginated rows. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminCollectionsByNameRows: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Row created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCollectionsByNameRows: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Rows deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminCollectionsByNameRowsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The row. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminCollectionsByNameRowsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Row deleted. */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminCollectionsByNameRowsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Row updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAddonsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Add-on deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Add-on not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAddonsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          name?: string | null
          field_type?: string | null
          required?: boolean | null
          choices?: unknown[] | null
          price_delta?: number | null
          position?: number | null
          status?: string | null
        }
      }
    }
    responses: {
      /** @description Add-on updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Add-on not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributeValuesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Attribute value deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute value not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributeValuesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          slug?: string | null
          value?: string | null
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Attribute value updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute value not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesIndex: {
    parameters: {
      query?: {
        /** @description Case-insensitive literal substring match on attribute name or slug. */
        q?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Attributes retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane",
         *       "position": 50
         *     }
         */
        'application/json': {
          slug: string
          name: string
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Attribute created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Attribute retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Attribute deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          slug?: string | null
          name?: string | null
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Attribute updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminAttributesValuesStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "value": "example",
         *       "position": 50
         *     }
         */
        'application/json': {
          slug: string
          value: string
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Attribute value created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Attribute not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCategoriesIndex: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Categories retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCategoriesStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "parent_uuid": "example",
         *       "position": 50,
         *       "blob_uuid": "example"
         *     }
         */
        'application/json': {
          slug: string
          name: string
          description?: string | null
          parent_uuid?: string | null
          position?: number | null
          blob_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Category created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Category ancestry changed concurrently; retry */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCategoriesShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Category retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Category not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCategoriesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Category deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Category not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCategoriesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          slug?: string | null
          name?: string | null
          description?: string | null
          parent_uuid?: string | null
          position?: number | null
          blob_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Category updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Category not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Category ancestry changed concurrently; retry */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCustomersIndex: {
    parameters: {
      query?: {
        /** @description Filter by email substring. */
        email?: string
        /** @description Sort field: last_order_at or total_spent. */
        sort?: 'last_order_at' | 'total_spent'
        /** @description Sort direction: asc or desc. */
        direction?: 'asc' | 'desc'
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Customers retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminCustomersShow: {
    parameters: {
      query: {
        /** @description Whether {key} is a user uuid or an email address. */
        by: 'user' | 'email'
      }
      header?: never
      path: {
        key: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Customer retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Customer not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDiscountsIndex: {
    parameters: {
      query?: {
        /** @description Filter by discount status. */
        status?: string
        /** @description Case-insensitive literal substring match on discount code. */
        q?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Discounts retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDiscountsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "code": "example",
         *       "type": "example",
         *       "value": 50,
         *       "min_subtotal": 50,
         *       "usage_limit": 50,
         *       "once_per_buyer": true,
         *       "status": "example",
         *       "starts_at": "example",
         *       "ends_at": "example"
         *     }
         */
        'application/json': {
          code: string
          type: string
          value: number
          min_subtotal?: number | null
          usage_limit?: number | null
          once_per_buyer?: boolean
          status?: string
          starts_at?: string | null
          ends_at?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Discount created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDiscountsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Discount retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Discount not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDiscountsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Discount deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Discount not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Discount has been redeemed and cannot be deleted */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDiscountsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          code?: string | null
          type?: string | null
          value?: number | null
          min_subtotal?: number | null
          usage_limit?: number | null
          once_per_buyer?: boolean | null
          status?: string | null
          starts_at?: string | null
          ends_at?: string | null
        }
      }
    }
    responses: {
      /** @description Discount updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Discount not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDownloadsDetach: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Download detached */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Download not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminDownloadsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          name?: string | null
          download_limit?: number | null
          expiry_days?: number | null
          position?: number | null
          status?: string | null
        }
      }
    }
    responses: {
      /** @description Download updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Download not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminEmailsShow: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminEmailsUpdate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminEntriesSearch: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminEntriesLinkShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        entryUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminGrantsRefundOverrideSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Override set */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Grant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Override already set */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminGrantsRefundOverrideClear: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Override cleared */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Grant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Override already cleared */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminGrantsRevoke: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Grant revoked */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Grant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Grant already revoked */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsIndex: {
    parameters: {
      query?: {
        /** @description Filter by location status: active or archived. */
        status?: 'active' | 'archived'
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock locations retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "code": "example",
         *       "kind": "example",
         *       "address": "example"
         *     }
         */
        'application/json': {
          name: string
          code: string
          /** @enum {string} */
          kind?: 'store' | 'warehouse' | 'other'
          address?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stock location created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed (including a code already in use) */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock location retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock location not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          revision?: number
          name?: string | null
          code?: string | null
          kind?: string | null
          address?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Stock location updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock location not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stock location was modified by another request (stale revision) */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsArchive: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock location archived */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock location not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The default location or a location holding stock cannot be archived */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsDefault: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Default stock location changed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock location not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A location was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The location is archived */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminLocationsUnarchive: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock location unarchived */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock location not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stock location was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMarketplaceShow: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMarketplaceActivate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMarketplaceCommission: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMarketplaceDeactivate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMarketplaceMaster: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMediaDetach: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Media detached */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Media not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMediaUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          role?: string | null
          alt?: string | null
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Media updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Media not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminMeta: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersIndex: {
    parameters: {
      query?: {
        /** @description Filter by order status. */
        status?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Orders retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsIndex: {
    parameters: {
      query?: {
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft orders retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          fulfillment_mode?: string | null
          customer_name?: string | null
          email?: string | null
          phone?: string | null
          user_uuid?: string | null
          stock_location_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft order created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft order retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          fulfillment_mode?: string | null
          customer_name?: string | null
          email?: string | null
          phone?: string | null
          user_uuid?: string | null
          stock_location_uuid?: string | null
          addresses?: unknown[] | null
          shipping_method?: string | null
          discount_code?: string | null
          manual_discount?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Draft order updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsCancel: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft order canceled */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsFinalize: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft order finalized */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Finalize conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsLinesStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          variant_uuid?: string
          quantity?: number
          addons?: unknown[] | null
          manual_discount?: unknown[] | null
          expected_revision?: number | null
          operation_id?: string | null
        }
      }
    }
    responses: {
      /** @description Replay of an already-applied operation_id */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft order line added */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Line rejected or validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsLinesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        lineUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft order line removed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order or line not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsLinesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        lineUuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          quantity?: number | null
          addons?: unknown[] | null
          manual_discount?: unknown[] | null
          expected_revision?: number | null
          operation_id?: string | null
        }
      }
    }
    responses: {
      /** @description Draft order line updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order or line not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Line rejected or validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersDraftsRecalculate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft order recalculated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Draft conflict */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersExport: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersSearch: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Order retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersArtifactDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft artifact deleted */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Order is not a deletable draft artifact */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersCancel: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Order canceled */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid order transition or unacknowledged payment-session risk */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersCompleteSale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersFulfill: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "tracking_ref": "example"
         *     }
         */
        'application/json': {
          tracking_ref?: string | null
        }
      }
    }
    responses: {
      /** @description Order fulfilled */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid order transition */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersInvoiceData: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Invoice data retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersMarkPaid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Order marked paid */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid order transition */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersNotesIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Notes retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersNotesStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "body": "example",
         *       "visibility": "example",
         *       "notify": true
         *     }
         */
        'application/json': {
          body: string
          /** @enum {string} */
          visibility: 'internal' | 'customer'
          notify?: boolean
        }
      }
    }
    responses: {
      /** @description Note added */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersPaymentLinkShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Payment link state retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersPaymentLinkStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Payment link created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Order is not an admin-origin order awaiting payment */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No public payment-link address is configured */
      503: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
    }
  }
  thalloCommerceAdminOrdersPaymentLinkDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Payment link revoked */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersPaymentLinkSend: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersPayments: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersRefundsIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Refunds retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminOrdersRefundsStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "amount": 50,
         *       "reason": "example",
         *       "restock": true
         *     }
         */
        'application/json': {
          amount?: number | null
          reason?: string | null
          lines?: unknown[] | null
          restock?: boolean
        }
      }
    }
    responses: {
      /** @description Refund recorded */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Order not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Idempotency conflict or concurrent refund */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Refund outcome unknown */
      503: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
    }
  }
  thalloCommerceAdminProductsIndex: {
    parameters: {
      query?: {
        /** @description Filter by product status. */
        status?: string
        /** @description Filter by product type. */
        type?: string
        /** @description Case-insensitive literal substring match on product name. */
        q?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Products retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "type": "example",
         *       "status": "example",
         *       "options": "example",
         *       "metadata": "example",
         *       "tax_class": "example",
         *       "variants": "example"
         *     }
         */
        'application/json': {
          slug: string
          name: string
          description?: string | null
          type?: string
          status?: string
          options?: unknown[] | null
          metadata?: unknown[] | null
          tax_class?: string | null
          variants: {
            sku?: string
            option_values?: unknown[]
            price?: number
            compare_at_price?: number | null
            currency?: string
            status?: string | null
            shipping_class_uuid?: string | null
            cost_price?: number | null
            barcode?: string | null
          }[]
          seller_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsBulkStatus: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "uuids": "example",
         *       "status": "example"
         *     }
         */
        'application/json': {
          uuids: string[]
          status: string
        }
      }
    }
    responses: {
      /** @description Bulk product status update processed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsLinkShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        productUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsLinkSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        productUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsLinkUnset: {
    parameters: {
      query?: never
      header?: never
      path: {
        productUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          slug?: string | null
          name?: string | null
          description?: string | null
          type?: string | null
          status?: string | null
          options?: unknown[] | null
          metadata?: unknown[] | null
          tax_class?: string | null
        }
      }
    }
    responses: {
      /** @description Product updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsAddonsIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Add-ons retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsAddonsStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "field_type": "example",
         *       "required": true,
         *       "price_delta": 50,
         *       "position": 50,
         *       "status": "example"
         *     }
         */
        'application/json': {
          name: string
          /** @enum {string} */
          field_type: 'select' | 'checkbox' | 'text'
          required?: boolean
          choices?: unknown[] | null
          price_delta?: number
          position?: number | null
          /** @enum {string} */
          status?: 'active' | 'inactive'
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Add-on created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsAttributesIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product attributes retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsAttributesSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "expected_revision": 50
         *     }
         */
        'application/json': {
          attributes?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Product attributes updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsCategoriesIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product categories retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsCategoriesSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "expected_revision": 50
         *     }
         */
        'application/json': {
          category_uuids?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Product categories updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsChildrenIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product children retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsChildrenSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "expected_revision": 50
         *     }
         */
        'application/json': {
          child_uuids?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Product children updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsMediaIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product media retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsMediaAttach: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "blob_uuid": "example",
         *       "role": "example",
         *       "alt": "example",
         *       "variant_uuid": "example"
         *     }
         */
        'application/json': {
          blob_uuid: string
          /** @enum {string} */
          role?: 'cover' | 'gallery'
          alt?: string | null
          variant_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Media attached */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsMediaReorder: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "expected_revision": 50
         *     }
         */
        'application/json': {
          positions?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Media reordered */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsOrdersIndex: {
    parameters: {
      query?: {
        /** @description Summary window in days, clamped to 1-365. Default 30. */
        days?: number
        /** @description Recent orders returned, clamped to 1-20. Default 5. */
        per_page?: number
      }
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product order activity retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsStockIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product stock retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsTagsIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product tags retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsTagsSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "expected_revision": 50
         *     }
         */
        'application/json': {
          tag_uuids?: unknown[] | null
          expected_revision?: number | null
        }
      }
    }
    responses: {
      /** @description Product tags updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Product not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Product was modified by another request */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminProductsVariantsStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "sku": "example",
         *       "option_values": "example",
         *       "price": 50,
         *       "compare_at_price": 50,
         *       "currency": "example",
         *       "status": "example",
         *       "shipping_class_uuid": "example",
         *       "cost_price": 50,
         *       "barcode": "example"
         *     }
         */
        'application/json': {
          sku: string
          option_values?: unknown[]
          price: number
          compare_at_price?: number | null
          currency: string
          status?: string | null
          shipping_class_uuid?: string | null
          cost_price?: number | null
          barcode?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Variant created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminRefundsList: {
    parameters: {
      query?: {
        /** @description Filter by refund status. */
        status?: string
        /** @description Filter by order uuid. */
        order?: string
        /** @description Only refunds completed on/after this date (Y-m-d), inclusive. */
        from?: string
        /** @description Only refunds completed on/before this date (Y-m-d), inclusive. */
        to?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Refunds retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminRefundsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Refund retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Refund not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReportsCustomers: {
    parameters: {
      query?: {
        /** @description Window start date (inclusive), Y-m-d. Defaults to 29 days before today. */
        from?: string
        /** @description Window end date (inclusive), Y-m-d. Defaults to today. */
        to?: string
        /** @description Rollup granularity: day, week, or month. Defaults to day. */
        group?: 'day' | 'week' | 'month'
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Customer report retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReportsProducts: {
    parameters: {
      query?: {
        /** @description Window start date (inclusive), Y-m-d. Defaults to 29 days before today. */
        from?: string
        /** @description Window end date (inclusive), Y-m-d. Defaults to today. */
        to?: string
        /** @description Sort field: quantity, revenue or net_sales. Defaults to revenue. */
        sort?: 'quantity' | 'revenue' | 'net_sales'
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Product report retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReportsSales: {
    parameters: {
      query?: {
        /** @description Window start date (inclusive), Y-m-d. Defaults to 29 days before today. */
        from?: string
        /** @description Window end date (inclusive), Y-m-d. Defaults to today. */
        to?: string
        /** @description Rollup granularity: day, week, or month. Defaults to day. */
        group?: 'day' | 'week' | 'month'
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Sales report retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReportsStock: {
    parameters: {
      query?: {
        /** @description Filter by stock status: out_of_stock or low_stock. Defaults to both. */
        status?: 'out_of_stock' | 'low_stock'
        /** @description Low-stock threshold override, 0-100000. Defaults to the configured value. */
        threshold?: number
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
        /** @description Restrict to one stock location: the threshold and status apply to that location's level quantity, and variants with no level row there are excluded. */
        location_uuid?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock report retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsIndex: {
    parameters: {
      query?: {
        /** @description Filter by review status. */
        status?: string
        /** @description Filter by product uuid. */
        product?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Reviews retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "product_uuid": "example",
         *       "rating": 50,
         *       "body": "example",
         *       "author_name": "example",
         *       "author_email": "user@example.com",
         *       "user_uuid": "example"
         *     }
         */
        'application/json': {
          product_uuid: string
          rating: number
          body: string
          author_name: string
          /** Format: email */
          author_email: string
          user_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Review created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsBulk: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "action": "example",
         *       "uuids": "example"
         *     }
         */
        'application/json': {
          /** @enum {string} */
          action: 'approve' | 'spam' | 'delete'
          uuids: string[]
        }
      }
    }
    responses: {
      /** @description Bulk review moderation processed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Review retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Review not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Review deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Review not found or not eligible for deletion */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsApprove: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Review approved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Review not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Review is not pending */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminReviewsSpam: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Review marked as spam */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Review not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Review is already spam */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminSettingsShow: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminSettingsUpdate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingClassesIndex: {
    parameters: {
      query?: {
        /** @description Case-insensitive literal substring match on class name or slug. */
        q?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping classes retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingClassesStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane"
         *     }
         */
        'application/json': {
          slug: string
          name: string
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping class created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingClassesShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping class retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping class not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingClassesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping class deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping class not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping class is still referenced by a variant */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingClassesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          name?: string | null
        }
      }
    }
    responses: {
      /** @description Shipping class updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping class not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (e.g. attempting to change slug) */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingMethodsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping method retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping method not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingMethodsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping method deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping method not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingMethodsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          label?: string | null
          config?: unknown[] | null
          position?: number | null
          enabled?: boolean | null
        }
      }
    }
    responses: {
      /** @description Shipping method updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping method not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesIndex: {
    parameters: {
      query?: {
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping zones retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "position": 50
         *     }
         */
        'application/json': {
          name: string
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping zone created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping zone retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping zone deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          name?: string | null
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Shipping zone updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesLocationsSet: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        'application/json': {
          locations?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Shipping zone locations updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesMethodsIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Shipping methods retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminShippingZonesMethodsStore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "kind": "example",
         *       "label": "example",
         *       "position": 50
         *     }
         */
        'application/json': {
          kind: string
          label: string
          config?: unknown[] | null
          position?: number | null
          enabled?: boolean | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Shipping method created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Shipping zone not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminStockMovements: {
    parameters: {
      query?: {
        /** @description Filter by variant uuid. */
        variant_uuid?: string
        /** @description Filter by stock location uuid. */
        location_uuid?: string
        /** @description Filter by movement reason, e.g. adjustment, transfer_out, transfer_in. */
        reason?: string
        /** @description Only movements on/after this date (Y-m-d, UTC), inclusive. */
        from?: string
        /** @description Only movements on/before this date (Y-m-d, UTC), inclusive. */
        to?: string
        /** @description When true, only write-off movements (built-in plus configured write-off reasons). */
        write_off?: boolean
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock movements retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminStockWriteoffs: {
    parameters: {
      query?: {
        /** @description Filter by variant uuid. */
        variant_uuid?: string
        /** @description Filter by stock location uuid. */
        location_uuid?: string
        /** @description Only write-offs on/after this date (Y-m-d, UTC), inclusive. */
        from?: string
        /** @description Only write-offs on/before this date (Y-m-d, UTC), inclusive. */
        to?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Write-off totals retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminStockTransfer: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "from": "example",
         *       "to": "example",
         *       "idempotency_key": "example",
         *       "lines": "example",
         *       "reference": "example"
         *     }
         */
        'application/json': {
          from: string
          to: string
          idempotency_key: string
          lines: unknown[]
          reference?: string | null
        }
      }
    }
    responses: {
      /** @description Replay of an already-applied transfer */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stock transferred */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The idempotency key was already used for a different transfer */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (including an unknown from/to location), or insufficient stock at the source (with shortages) */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminStockTransfersShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Stock transfer retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stock transfer not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminStockAdjust: {
    parameters: {
      query?: never
      header?: never
      path: {
        variantUuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "delta": 50,
         *       "reason": "example",
         *       "reference_uuid": "example",
         *       "location_uuid": "example",
         *       "note": "example",
         *       "unit_cost": 50
         *     }
         */
        'application/json': {
          delta: number
          reason?: string
          reference_uuid?: string | null
          location_uuid?: string | null
          note?: string | null
          unit_cost?: number | null
        }
      }
    }
    responses: {
      /** @description Stock adjusted */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed (reason, delta, unit_cost, note, or an unknown or archived location_uuid) */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTagsIndex: {
    parameters: {
      query?: {
        /** @description Case-insensitive literal substring match on tag name or slug. */
        q?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Tags retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTagsStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane"
         *     }
         */
        'application/json': {
          slug: string
          name: string
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Tag created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTagsShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Tag retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tag not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTagsDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Tag deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tag not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTagsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Tag updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tag not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTaxRatesIndex: {
    parameters: {
      query?: {
        /** @description Filter by ISO-3166 alpha-2 country code. */
        country?: string
        /** @description Filter by tax class slug. */
        class?: string
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Tax rates retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTaxRatesStore: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "country": "example",
         *       "state": "example",
         *       "postcode_pattern": "example",
         *       "rate_bps": 50,
         *       "label": "example",
         *       "priority": 50,
         *       "class": "example"
         *     }
         */
        'application/json': {
          country: string
          state?: string | null
          postcode_pattern?: string | null
          rate_bps: number
          label: string
          priority?: number | null
          shipping_taxable?: boolean | null
          class?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Tax rate created */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTaxRatesShow: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Tax rate retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tax rate not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTaxRatesDestroy: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Tax rate deleted */
      204: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tax rate not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminTaxRatesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          country?: string | null
          state?: string | null
          postcode_pattern?: string | null
          rate_bps?: number | null
          label?: string | null
          priority?: number | null
          shipping_taxable?: boolean | null
          class?: string | null
        }
      }
    }
    responses: {
      /** @description Tax rate updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Tax rate not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminVariantsBulkPrice: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "items": "example"
         *     }
         */
        'application/json': {
          items: {
            uuid?: string
            price?: number
          }[]
        }
      }
    }
    responses: {
      /** @description Bulk variant price update processed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminVariantsLookup: {
    parameters: {
      query: {
        /** @description The scanned code: matched exactly against barcode, then SKU. At most 64 characters once trimmed. */
        code: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Lookup result */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminVariantsUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          sku?: string | null
          option_values?: unknown[] | null
          price?: number | null
          compare_at_price?: number | null
          currency?: string | null
          status?: string | null
          shipping_class_uuid?: string | null
          cost_price?: number | null
          barcode?: string | null
        }
      }
    }
    responses: {
      /** @description Variant updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Variant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminVariantsDownloadsIndex: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Downloads retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloCommerceAdminVariantsDownloadsAttach: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "blob_uuid": "example",
         *       "name": "Jane",
         *       "download_limit": 50,
         *       "expiry_days": 50,
         *       "position": 50
         *     }
         */
        'application/json': {
          blob_uuid: string
          name: string
          download_limit?: number | null
          expiry_days?: number | null
          position?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Download attached */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Variant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContenttypes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description All content types. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              content_types?: {
                id?: number
                uuid?: string
                slug?: string
                name?: string
                description?: string | null
                cache_ttl?: number | null
                public_delivery?: boolean
                mount_at_root?: boolean
                status?: string
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                schema_version?: number
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminContenttypes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug",
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "cache_ttl": "example",
         *       "public_delivery": true,
         *       "mount_at_root": true,
         *       "schema": "example"
         *     }
         */
        'application/json': {
          /** @description Unique lowercase content-type slug (1–160 chars). */
          slug: string
          /** @description Human-readable content-type name. */
          name: string
          /** @description Optional description of the content type. */
          description?: string | null
          /** @description Optional delivery Cache-Control max-age override in seconds. */
          cache_ttl?: number | null
          /** @description Whether published delivery routes may be read without an API key. */
          public_delivery?: boolean
          /** @description Whether entries serve at /{slug} instead of /{type}/{slug}. */
          mount_at_root?: boolean
          schema?: {
            name?: string
            type?: string
            required?: boolean | null
            localized?: boolean | null
            filterable?: boolean | null
            filter_type?: string | null
            enum?: string[]
            format?: string | null
            reference_type?: string | null
            multiple?: boolean | null
            max_items?: number | null
            reference_slug_field?: string | null
            /** @description Block-type allowlist for a `blocks` field (picker-only unless enforce_block_types). */
            block_types?: string[]
            /** @description Opt-in hard server-side enforcement of `block_types`; default false. */
            enforce_block_types?: boolean
            /** @description Anchored regex body a string/text value must fully match. */
            pattern?: string | null
            /** @description Inclusive lower bound for a `number` field (ints coerce). */
            min?: number | null
            /** @description Inclusive upper bound for a `number` field (ints coerce). */
            max?: number | null
            /** @description What the entry form calls the field (80 characters at most). */
            label?: string | null
          }[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Content type created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              content_type?: {
                id?: number
                uuid?: string
                slug?: string
                name?: string
                description?: string | null
                cache_ttl?: number | null
                public_delivery?: boolean
                mount_at_root?: boolean
                status?: string
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                schema_version?: number
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid slug/name, duplicate slug, or invalid field schema. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContenttypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The content type. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              content_type?: {
                id?: number
                uuid?: string
                slug?: string
                name?: string
                description?: string | null
                cache_ttl?: number | null
                public_delivery?: boolean
                mount_at_root?: boolean
                status?: string
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                schema_version?: number
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminContenttypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Content type deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminContenttypesBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "cache_ttl": "example",
         *       "public_delivery": true,
         *       "mount_at_root": true
         *     }
         */
        'application/json': {
          name?: string | null
          description?: string | null
          cache_ttl?: number | null
          public_delivery?: boolean | null
          /** @description Whether entries serve at /{slug} instead of /{type}/{slug}. */
          mount_at_root?: boolean | null
        }
      }
    }
    responses: {
      /** @description Content type updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              content_type?: {
                id?: number
                uuid?: string
                slug?: string
                name?: string
                description?: string | null
                cache_ttl?: number | null
                public_delivery?: boolean
                mount_at_root?: boolean
                status?: string
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                schema_version?: number
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid value (empty name). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContenttypesBySlugMigrations: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Schema migrations for the content type. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminContenttypesBySlugMigrations: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "ops": "example"
         *     }
         */
        'application/json': {
          ops: unknown[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Migration started; poll the returned migration row for progress. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A migration is already running. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid migration operations. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContenttypesBySlugMigrationsByMigrationuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
        migrationUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The migration row with progress counters and failure report. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such migration. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminContenttypesBySlugRedirects: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Redirects retrieved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown content type slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminContenttypesBySlugRedirects: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "locale": "example",
         *       "source_slug": "example",
         *       "target": "example"
         *     }
         */
        'application/json': {
          locale: string
          source_slug: string
          target: unknown[]
          status?: number
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Redirect created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown content type or target. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Source slug conflicts with a live route. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid status, unsafe target URL, or ambiguous target. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminContenttypesBySlugSchema: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "schema": "example"
         *     }
         */
        'application/json': {
          schema: {
            name?: string
            type?: string
            required?: boolean | null
            localized?: boolean | null
            filterable?: boolean | null
            filter_type?: string | null
            enum?: string[]
            format?: string | null
            reference_type?: string | null
            multiple?: boolean | null
            max_items?: number | null
            reference_slug_field?: string | null
            /** @description Block-type allowlist for a `blocks` field (picker-only unless enforce_block_types). */
            block_types?: string[]
            /** @description Opt-in hard server-side enforcement of `block_types`; default false. */
            enforce_block_types?: boolean
            /** @description Anchored regex body a string/text value must fully match. */
            pattern?: string | null
            /** @description Inclusive lower bound for a `number` field (ints coerce). */
            min?: number | null
            /** @description Inclusive upper bound for a `number` field (ints coerce). */
            max?: number | null
            /** @description What the entry form calls the field (80 characters at most). */
            label?: string | null
          }[]
        }
      }
    }
    responses: {
      /** @description Schema updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              content_type?: {
                id?: number
                uuid?: string
                slug?: string
                name?: string
                description?: string | null
                cache_ttl?: number | null
                public_delivery?: boolean
                mount_at_root?: boolean
                status?: string
                schema?: {
                  name?: string
                  /** @enum {string} */
                  type?:
                    | 'string'
                    | 'text'
                    | 'number'
                    | 'boolean'
                    | 'datetime'
                    | 'enum'
                    | 'reference'
                    | 'asset'
                    | 'json'
                    | 'blocks'
                    | 'token'
                    | 'box'
                  required?: boolean | null
                  localized?: boolean | null
                  filterable?: boolean | null
                  filter_type?: string | null
                  enum?: string[]
                  format?: string | null
                  reference_type?: string | null
                  multiple?: boolean | null
                  max_items?: number | null
                  reference_slug_field?: string | null
                  block_types?: string[]
                  enforce_block_types?: boolean
                  pattern?: string | null
                  min?: number | null
                  max?: number | null
                  domain?: string | null
                  label?: string | null
                }[]
                schema_version?: number
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No content type with that slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid field schema. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminDocsSetup: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "type": "example",
         *       "sections": "example"
         *     }
         */
        'application/json': {
          /** @description The type's slug, which is the URL: `docs` serves /docs. Default `docs`. */
          type?: string | null
          /** @description The sidebar's groups, in order (lower-case, hyphenated). */
          sections?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description The type already existed; `missing` names the fields it lacks. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The type was created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The type or a section cannot be a URL segment. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntries: {
    parameters: {
      query: {
        /** @description Content type slug to list. */
        type: string
        /** @description Case-insensitive substring filter on the derived display title. */
        q?: string
        /** @description Page number (default 1). */
        page?: number
        /** @description Items per page (clamped to thallo.delivery.max_per_page; default default_per_page). */
        perPage?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description A page of entries. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              entries?: unknown[]
              total?: number
              current_page?: number
              per_page?: number
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown content type slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Missing/invalid `type`. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntries: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "content_type": "example",
         *       "locale": "example"
         *     }
         */
        'application/json': {
          /** @description Slug of the content type to create an entry for. */
          content_type: string
          /** @description BCP-47 locale for the seeded draft, e.g. "en". Defaults to the i18n default locale. */
          locale?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Entry created with an empty draft. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              entry?: {
                id?: number
                uuid?: string
                content_type_uuid?: string
                content_type?: string | null
                display_title?: string
                /** @enum {string} */
                status?: 'active' | 'archived' | 'deleted'
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
              draft?: {
                id?: number
                entry_uuid?: string
                locale?: string
                fields?: Record<string, never>
                schema_version?: number
                lock_version?: number
                updated_by?: string | null
                /** Format: date-time */
                updated_at?: string
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown content type. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The entry. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              entry?: {
                id?: number
                uuid?: string
                content_type_uuid?: string
                content_type?: string | null
                display_title?: string
                /** @enum {string} */
                status?: 'active' | 'archived' | 'deleted'
                created_by?: string | null
                /** Format: date-time */
                created_at?: string
                /** Format: date-time */
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminEntriesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Entry is referenced by published content. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuidDraftByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The draft. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              draft?: {
                id?: number
                entry_uuid?: string
                locale?: string
                fields?: Record<string, never>
                schema_version?: number
                lock_version?: number
                updated_by?: string | null
                /** Format: date-time */
                updated_at?: string
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No draft for that entry/locale. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminEntriesByUuidDraftByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "fields": "example",
         *       "lock_version": "example",
         *       "preview_revision": 50,
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          /** @description Draft field values keyed by the content type's field names. */
          fields?: unknown[]
          /** @description Optimistic-lock counter echoed from the last read. */
          lock_version?: number | null
          preview_revision?: number | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Draft saved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              draft?: {
                id?: number
                entry_uuid?: string
                locale?: string
                fields?: Record<string, never>
                schema_version?: number
                lock_version?: number
                updated_by?: string | null
                /** Format: date-time */
                updated_at?: string
              }
              preview_cleared?: boolean
              /** @description string, from: string, to: string}> What the palette normalised on save */
              palette_rewrites?: unknown[]
              palette_generation?: number
              /** @description The complete batch of replacement records newer than the request's */
              palette_replacements?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stale lock_version — the draft was modified by another writer. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Field validation failed against the content type schema. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminEntriesByUuidDraftByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Draft discarded. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No draft for that entry/locale. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidDraftByLocaleRestore: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "version_uuid": "example",
         *       "lock_version": 50,
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          version_uuid: string
          lock_version: number
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description The restored draft, with the palette fields. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not this entry's version. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stale draft. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Palette refusal. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuidLocales: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry locale variants. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              locales?: {
                locale?: string
                has_draft?: boolean
                is_published?: boolean
                route_slug?: string | null
                /** Format: date-time */
                draft_updated_at?: string | null
                /** Format: date-time */
                published_at?: string | null
                scheduled?: {
                  publish?: string | null
                  unpublish?: string | null
                  last_failure?: {
                    action?: string
                    run_at?: string | null
                    reason?: string
                  } | null
                } | null
              }[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidLocalesByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "source_locale": "example",
         *       "overwrite": true
         *     }
         */
        'application/json': {
          source_locale?: string | null
          overwrite?: boolean
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Locale draft created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              draft?: {
                id?: number
                entry_uuid?: string
                locale?: string
                fields?: Record<string, never>
                schema_version?: number
                lock_version?: number
                updated_by?: string | null
                /** Format: date-time */
                updated_at?: string
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft already exists. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid locale or source locale. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidPreviewByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "version_uuid": "example",
         *       "theme": "example",
         *       "accent": "example",
         *       "neutral": "example",
         *       "radius": "example",
         *       "font": "example",
         *       "background": "example",
         *       "font_text_family": "example",
         *       "font_headings_family": "example",
         *       "palette": "example"
         *     }
         */
        'application/json': {
          /** @description UUID of a historical version to pin instead of the current draft. */
          version_uuid?: string | null
          /** @description Per-preview theme name, signed into the token; validated via */
          theme?: string | null
          /** @description Per-preview accent family (theme-color-config spec §6); enum-validated. */
          accent?: string | null
          /** @description Per-preview neutral family; enum-validated. */
          neutral?: string | null
          /** @description Per-preview design settings (the Appearance page's pending Corners, */
          radius?: string | null
          font?: string | null
          background?: string | null
          /** @description Pending Custom Text family: a font library ID, or `none` to take a saved one off. */
          font_text_family?: string | null
          /** @description Pending Custom Headings family, the same way. */
          font_headings_family?: string | null
          /** @description Pending palette (custom palette spec §5.1): `neutral_custom` (six */
          palette?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Preview token minted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              token?: string
              /** Format: date-time */
              expires_at?: string
              expires_in?: number
              theme_url?: string | null
              epoch?: string | null
              revision?: number | null
              /** @description string, target: string, label: string}|null */
              layout?: unknown[] | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidPreviewByLocaleApply: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "token": "example",
         *       "fields": "example",
         *       "epoch": "example",
         *       "base_revision": 50,
         *       "operations": "example",
         *       "debug_changed": "example"
         *     }
         */
        'application/json': {
          token: string
          /** @description Working field values keyed by the content type's field names. */
          fields?: unknown[]
          epoch?: string | null
          base_revision?: number | null
          /** @description The committed operations since `base_revision`. */
          operations?: unknown[] | null
          /** @description The client's affected-block ids (development assertion only). */
          debug_changed?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Working copy accepted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              epoch?: string
              revision?: number
              baseline?: number
              style_generation?: number
              /** Format: date-time */
              applied_at?: string
              /** @description Root block id => annotated markup; null = whole page. */
              fragments?: string[] | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid or re-pointed token. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Version-pinned token (PREVIEW_VERSION_PINNED), active block migration (BLOCK_MIGRATION_IN_PROGRESS) or a stale epoch/base revision (PREVIEW_REVISION_STALE, carrying the current pair). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The preview token has expired. */
      410: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Field validation failed. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidPublishByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry published. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              version_uuid?: string | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry/draft to publish. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A publish gate blocked the publish (e.g. review workflow: not approved). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Draft fields fail schema validation. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidRollbackByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "version_uuid": "example"
         *     }
         */
        'application/json': {
          /** @description UUID of the version to re-publish. */
          version_uuid: string
        }
      }
    }
    responses: {
      /** @description Rolled back — names the version ACTUALLY pinned (a newly materialized one when block migrations re-projected the fields). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              version_uuid?: string
              version?: number
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Missing or invalid version_uuid (or it does not belong to this entry+locale). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuidRoutes: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry routes. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminEntriesByUuidRoutesByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "slug": "example-slug"
         *     }
         */
        'application/json': {
          slug: string
        }
      }
    }
    responses: {
      /** @description Route assigned. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No entry with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Slug already in use. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminEntriesByUuidRoutesByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Route removed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuidSchedules: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Schedules retrieved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidSchedulesByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "action": "example",
         *       "run_at": "example"
         *     }
         */
        'application/json': {
          action: string
          run_at: string
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Schedule created or rescheduled. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Entry not found or deleted. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid schedule payload. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminEntriesByUuidSchedulesByScheduleuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        scheduleUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Schedule canceled. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Schedule is not pending. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminEntriesByUuidUnpublishByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry unpublished. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminEntriesByUuidVersionsByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Entry versions. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminExtensions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Installed extensions. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Authentication required */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing the system.access permission */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminExtensionsDisable: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Extension disabled. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Refused (protected/unwritable/lock) or the operation failed. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminExtensionsEnable: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Extension enabled (a stale provider cache carries a warning). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Refused (protected/unwritable/lock) or the operation failed. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminExtensionsByVendorByNameReadme: {
    parameters: {
      query?: never
      header?: never
      path: {
        vendor: string
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Rendered README (or found=false when the package ships none). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Not modified (ETag matched). */
      304: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such installed extension. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFormsubmissions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Submission summaries. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminFormsubmissionsDelete: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted; `deleted` is how many. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No list of uuids, or more than 500. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFormsubmissionsExportcsv: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description A text/csv attachment. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFormsubmissionsForms: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The forms. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFormsubmissionsUnreadcount: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The unread count. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFormsubmissionsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The submission. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown submission. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminFormsubmissionsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown submission. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminFormsubmissionsByUuidRead: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Marked read. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown submission. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminHealth: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Health report. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              health?: {
                status?: string
                version?: string
                environment?: string
                timestamp?: string
                php_version?: string
                memory_used?: number
                memory_peak?: number
                memory_limit?: string
                disk_free?: number
                disk_total?: number
                checks?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminIcons: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Sorted icon names. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Render pack unavailable. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown set. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminImportexportJobsByUuidDownload: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The export result file (application/x-ndjson). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such export job, or no result is available yet. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminImportexportUpload: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stored; returns disk + path. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Missing file, wrong type, or too large. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminLocalesByLocaleUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Published and draft entry counts for the locale. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              published_entries?: number
              draft_entries?: number
            }
          }
        }
      }
      /** @description Not authenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Missing content.manage permission. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminMedia: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Media page. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminMediaByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Media item. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such media. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminMediaByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such media. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminMediaByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Updated media item. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such media. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminMediaByUuidOptimize: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Optimized media + before/after sizes. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such media. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Not an image. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminMediaByUuidUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Referencing entries. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminNavigationMenus: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Menu summaries (slug, name, item_count, lock_version). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminNavigationMenus: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The created menu. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Slug already exists. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid slug/name. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminNavigationMenusReorder: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The reordered menu summaries. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Payload is not the exact set of existing menus (dupe/unknown/missing). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminNavigationMenusBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Menu + tree + lock_version + echoed locale. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown menu. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminNavigationMenusBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Renamed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown menu. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminNavigationMenusBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown menu. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminNavigationMenusBySlugItems: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The updated editor payload. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown menu. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Stale lock_version. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid tree (kind, url, labels, depth, count, target). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminNavigationMenusBySlugUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The places, regions first: kind, id, label, content_type. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown menu. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminPatterns: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Sections, then pages. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              /** @description Sections in their categories' order, then pages. */
              patterns?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A `surface` this site has no layout for. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRbacPermissions: {
    parameters: {
      query?: {
        /** @description Page number for pagination (default: 1) */
        page?: number
        /** @description Number of items per page (default: 25) */
        per_page?: number
        /** @description Search term for permission name or slug */
        search?: string
        /** @description Filter by permission category */
        category?: string
        /** @description Filter by resource type */
        resource_type?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Permissions retrieved successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRbacPermissionsBatchassign: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "user_uuid": "example",
         *       "permissions": "example",
         *       "options": "example"
         *     }
         */
        'application/json': {
          user_uuid: string
          permissions: unknown[]
          options?: unknown[]
        }
      }
    }
    responses: {
      /** @description Permissions granted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for this user or permission. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRbacPermissionsBatchrevoke: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "user_uuid": "example",
         *       "permission_slugs": "example"
         *     }
         */
        'application/json': {
          user_uuid: string
          permission_slugs: string[]
        }
      }
    }
    responses: {
      /** @description Permissions revoked. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for this user. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRbacRoles: {
    parameters: {
      query?: {
        /** @description Page number for pagination (default: 1) */
        page?: number
        /** @description Number of items per page (default: 25) */
        per_page?: number
        /** @description Search term for role name or slug */
        search?: string
        /** @description Filter by role status */
        status?: 'active' | 'inactive'
        /** @description Filter by role hierarchy level */
        level?: number
        /** @description Return roles as a hierarchical tree structure */
        tree?: boolean
        /** @description Include soft-deleted roles */
        include_deleted?: boolean
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Roles retrieved successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRbacRoles: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "slug": "example-slug",
         *       "description": "A short description.",
         *       "parent_uuid": "example",
         *       "level": "example",
         *       "status": "example",
         *       "metadata": "example"
         *     }
         */
        'application/json': {
          name: string
          slug: string
          description?: string | null
          parent_uuid?: string | null
          level?: number | null
          status?: string | null
          metadata?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Role created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for your level. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminRbacRolesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "parent_uuid": "example",
         *       "status": "example",
         *       "metadata": "example"
         *     }
         */
        'application/json': {
          name?: string | null
          description?: string | null
          parent_uuid?: string | null
          status?: string | null
          metadata?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Role updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for your level. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminRbacRolesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Role deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for your level. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRbacRolesByUuidPermissions: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Role permissions retrieved successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Role not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminRbacRolesByUuidPermissions: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "permission_uuids": "example"
         *     }
         */
        'application/json': {
          permission_uuids?: string[]
        }
      }
    }
    responses: {
      /** @description Role permissions replaced. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Not allowed for your level, or a permission you do not hold. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description An unknown permission. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRbacUsersByUseruuidPermissions: {
    parameters: {
      query?: {
        /** @description Return only active permissions (default: true) */
        active_only?: boolean
      }
      header?: never
      path: {
        user_uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description User permissions retrieved successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRbacUsersByUseruuidRoles: {
    parameters: {
      query?: {
        /** @description JSON-encoded scope filter */
        scope?: string
      }
      header?: never
      path: {
        user_uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description User roles retrieved successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description User not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminRedirectsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Redirect deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No redirect with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRegions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Regions with palettes. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminRegions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "regions": "example",
         *       "expected": "example",
         *       "token": "example",
         *       "preview_revision": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          /** @description array{blocks?: list<array<string,mixed>>, settings?: array<string,mixed>}> */
          regions?: unknown[]
          /** @description ?int> every region's lock_version as loaded; null = no row yet */
          expected?: unknown[] | null
          token?: string | null
          /** @description string, revision: int}|null */
          preview_revision?: unknown[] | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Saved; both regions as committed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A region changed since it was loaded (REGION_VERSION_CONFLICT). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The candidate is invalid, or the expected versions are missing. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRegionsPreviewApply: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "token": "example",
         *       "regions": "example",
         *       "epoch": "example",
         *       "base_revision": 50,
         *       "operations": "example"
         *     }
         */
        'application/json': {
          token: string
          /** @description array{blocks?: list<array<string,mixed>>, settings?: array<string,mixed>}> */
          regions?: unknown[]
          epoch?: string | null
          base_revision?: number | null
          operations?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Accepted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The working copy moved on (PREVIEW_REVISION_STALE). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The session expired. */
      410: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A region is invalid, or a block id is used in both. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRegionsPreviewSession: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "page": "example"
         *     }
         */
        'application/json': {
          page?: string | null
        }
      }
    }
    responses: {
      /** @description Session minted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminRegionsBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        slug: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "blocks": "example",
         *       "settings": "example",
         *       "expected": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          /** @description Ordered {id,type,data} block list. */
          blocks?: unknown[]
          /** @description Fixed per-region settings vocabulary. */
          settings?: unknown[]
          /** @description ?int> BOTH regions' lock_version as loaded (regions-stage spec §4.5). */
          expected?: unknown[] | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Region saved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown region slug. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Out-of-palette block, schema violation, or unknown setting. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminLayouts: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The layouts. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminLayoutsPreviewApply: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "token": "example",
         *       "layout": "example",
         *       "epoch": "example",
         *       "base_revision": 50,
         *       "operations": "example"
         *     }
         */
        'application/json': {
          token: string
          /** @description list<array<string,mixed>>, settings?: array<string,mixed>} */
          layout?: unknown[]
          epoch?: string | null
          base_revision?: number | null
          operations?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Accepted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The working copy moved on (PREVIEW_REVISION_STALE). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The session expired (LAYOUT_SESSION_EXPIRED) or its layout was removed (LAYOUT_SESSION_RETIRED). */
      410: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The layout is invalid. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminLayoutsPreviewSession: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "surface": "example",
         *       "target": "example",
         *       "sample": "example"
         *     }
         */
        'application/json': {
          surface: string
          target: string
          sample?: string | null
        }
      }
    }
    responses: {
      /** @description Session opened. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description An unknown surface, or a target that cannot be opened: closed while its pages are still on the site (its blocks not installed), or off the site with no layout kept. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminLayoutsBySurfaceByTarget: {
    parameters: {
      query?: never
      header?: never
      path: {
        surface: string
        target: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "token": "example",
         *       "layout": "example",
         *       "expected_lock_version": 50,
         *       "preview_revision": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          token: string
          /** @description list<array<string,mixed>>, settings?: array<string,mixed>} */
          layout?: unknown[]
          expected_lock_version: number
          /** @description string, revision?: int}|null */
          preview_revision?: unknown[] | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Saved; the layout as committed. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Someone saved or removed it since (LAYOUT_VERSION_CONFLICT). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The editing session expired or its layout was removed. */
      410: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The layout is invalid. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminLayoutsBySurfaceByTarget: {
    parameters: {
      query?: never
      header?: never
      path: {
        surface: string
        target: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Removed; the tombstone's version. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Someone saved or removed it since (LAYOUT_VERSION_CONFLICT). */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminLayoutsBySurfaceByTargetSamples: {
    parameters: {
      query?: never
      header?: never
      path: {
        surface: string
        target: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The samples. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderStyleschema: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The style schema. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              version?: number
              breakpoints?: Record<string, never>
              properties?: unknown[]
              /** @description The `settings.advanced` paths. */
              advanced?: unknown[]
              vocabulary?: {
                version?: number
                domains?: Record<string, never>
                values?: Record<string, never>
              }
              palette?: {
                /** @description how many brand colours the deployment allows (`theme.brand_colors.max`; 0 = off) */
                limit?: number
                /** @description the configured and replacing brand colours (`brand-N`), in the author's order */
                order?: unknown[]
                /** @description array<string,mixed>> `brand-N` => {name, hex, state: configured|replacing, */
                slots?: unknown[]
                /** @description `color.<name>` => light-mode hex (no transparent, no brand slots) */
                swatches?: string[]
                /** @description `color.<name>` => label (brand colours: the author's name, removed ones too) */
                labels?: string[]
                /** @description whether the reader may manage brand colours (`content.manage`) */
                can_manage?: boolean
                /** @description whether the site renders a dark mode: the dark base applies only then */
                color_mode?: boolean
                /** @description the palette generation the slots were read at */
                generation?: number
                /** @description {after, through, records: list<{id, slot, map, completed_generation}>} — */
                replacements?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderTemplates: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Merged listing with per-path origin (db|theme|package|default). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderTemplatesByPath: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Source + origin; filesystem sources are the copy-from-disk start. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown theme, invalid path, or nothing at this path. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminRenderTemplatesByPath: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
      }
      cookie?: never
    }
    /** @description The full Twig source to save as the new current version. */
    requestBody: {
      content: {
        'application/json': {
          source?: string
        }
      }
    }
    responses: {
      /** @description Saved and live; response carries the new version uuid. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown theme. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid path/source, or policy violations ({line, message} list). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminRenderTemplatesByPath: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Override deactivated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No active override at this path. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderTemplatesByPathVersions: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Versions: {uuid, created_by, created_at, current}. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description This path has never been saved. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderTemplatesByPathVersionsByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The immutable stored source. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown version for this path. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRenderTemplatesByPathVersionsByUuidRestore: {
    parameters: {
      query?: never
      header?: never
      path: {
        path: string
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Restored; response carries the NEW version uuid. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown version for this path. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The stored version violates the CURRENT policy ({line, message} list). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderThemes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Selectable themes + the currently active theme. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminRenderThemes: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Created; response carries the new theme and the refreshed theme list. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Invalid name/source, name taken, or the themes directory is not writable. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminSavedsections: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "block": "example",
         *       "category": "example",
         *       "description": "A short description.",
         *       "scope": "example",
         *       "region": "example",
         *       "surface": "example",
         *       "target": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          name?: string
          block?: unknown[]
          category?: string | null
          description?: string | null
          scope?: string | null
          region?: string | null
          surface?: string | null
          target?: string | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Saved; the library entry. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The caller may not change sections of that scope. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A missing name, a block a page save would refuse, one its region does not take, or one its layout does not. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminSavedsectionsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The caller may not change sections of its scope. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description No such saved section. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminSavedsectionsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "category": "example",
         *       "description": "A short description."
         *     }
         */
        'application/json': {
          name?: string | null
          category?: string | null
          description?: string | null
        }
      }
    }
    responses: {
      /** @description Renamed; the library entry. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The caller may not change sections of its scope. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description No such saved section. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminScheduledtasks: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Scheduled tasks. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              tasks?: {
                name?: string
                description?: string
                schedule?: string
                next_run?: string | null
                enabled?: boolean
                handler_class?: string
                queue?: string
                id?: string | null
                last_success_at?: string | null
                last_failure_at?: string | null
                failing?: boolean
                last_error?: string | null
                rerun_command?: string | null
              }[]
              outcomes_unavailable?: boolean
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminScheduledtasksByNameRun: {
    parameters: {
      query?: never
      header?: never
      path: {
        name: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Task queued. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              name?: string
              job_id?: string
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such task. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Task has no runnable handler. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminSeoMetaByEntryuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        entryUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The override row, or an empty object when unset. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminSeoMetaByEntryuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        entryUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The stored override row after the upsert. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Non-string field, over-length value, or unknown enum value. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloAccountAdminSettingsShow: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Current account settings. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              /** @description string, path: string}> */
              pages?: unknown[]
              after_login?: string | null
              after_logout?: string | null
              /** @description list<array{label: string, path: string}>, */
              suggestions?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloAccountAdminSettingsUpdate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "after_login": "example",
         *       "after_logout": "example"
         *     }
         */
        'application/json': {
          after_login?: string | null
          after_logout?: string | null
        }
      }
    }
    responses: {
      /** @description Settings saved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              /** @description string, path: string}> */
              pages?: unknown[]
              after_login?: string | null
              after_logout?: string | null
              /** @description list<array{label: string, path: string}>, */
              suggestions?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A redirect is not a safe application-relative path. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminSettingsGeneral: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Current general settings. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              settings?: {
                site_name?: string
                site_preview_url?: string
                default_locale?: string
                default_per_page?: number
                max_per_page?: number
                cache_ttl?: number
                scheduler_enabled?: boolean
                webhooks_enabled?: boolean
                search_enabled?: boolean
                homepage_entry?: string
                site_logo?: string
                admin_url?: string
                /** @description Content types with public listings/archives. */
                listing_types?: string[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminSettingsGeneral: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "site_name": "example",
         *       "site_preview_url": "example",
         *       "default_locale": "example",
         *       "default_per_page": "example",
         *       "max_per_page": "example",
         *       "cache_ttl": "example",
         *       "scheduler_enabled": true,
         *       "webhooks_enabled": true,
         *       "search_enabled": true,
         *       "homepage_entry": "example",
         *       "site_logo": "example",
         *       "site_logo_dark": "example",
         *       "site_favicon": "example",
         *       "theme": "example",
         *       "theme_accent": "example",
         *       "theme_neutral": "example",
         *       "theme_radius": "example",
         *       "theme_font": "example",
         *       "theme_font_text_family": "example",
         *       "theme_font_headings_family": "example",
         *       "theme_background": "example",
         *       "theme_color_mode": "example",
         *       "theme_neutral_custom": "example",
         *       "theme_dark_base": "example",
         *       "theme_brand_colors": "example",
         *       "admin_url": "example",
         *       "listing_types": "example",
         *       "hide_blocks": "example"
         *     }
         */
        'application/json': {
          site_name?: string | null
          site_preview_url?: string | null
          default_locale?: string | null
          default_per_page?: number | null
          max_per_page?: number | null
          cache_ttl?: number | null
          scheduler_enabled?: boolean | null
          webhooks_enabled?: boolean | null
          /** @description The `thallo.search` capability switch (public search API + reindexing). */
          search_enabled?: boolean | null
          homepage_entry?: string | null
          /** @description Asset uuid of the site logo; '' clears (site name shows instead). */
          site_logo?: string | null
          site_logo_dark?: string | null
          site_favicon?: string | null
          /** @description Live theme name; '' clears to the env/config default. */
          theme?: string | null
          /** @description Accent: a colour family, or the brand colour as a hex; validated in the controller. */
          theme_accent?: string | null
          /** @description Neutral Tailwind family; enum-validated in the controller. */
          theme_neutral?: string | null
          /** @description Corner radius scale: sharp | soft | round; enum-validated in the controller. */
          theme_radius?: string | null
          /** @description Typeface pairing, or `custom`; enum-validated in the controller. */
          theme_font?: string | null
          /** @description Custom's Text family: a built-in or a current family's ID; '' clears (and stays). */
          theme_font_text_family?: string | null
          /** @description Custom's Headings family, the same way; '' clears (headings follow the text). */
          theme_font_headings_family?: string | null
          /** @description Page ground: plain | tinted; enum-validated in the controller. */
          theme_background?: string | null
          /** @description Colour mode: system | light | dark; enum-validated in the controller. */
          theme_color_mode?: string | null
          /** @description Custom neutral: JSON {bg,surface,surface_2,ink,muted,line} of hex; '' resets it. */
          theme_neutral_custom?: string | null
          /** @description Dark-mode base family under Custom; enum-validated in the controller. */
          theme_dark_base?: string | null
          /** @description The brand colour list (custom palette spec §2.3): `{"base": <revision>, */
          theme_brand_colors?: string | null
          /** @description Where the admin is, when hosted elsewhere; '' means this site's own, at /admin. */
          admin_url?: string | null
          /** @description Content types with public listings/archives; */
          listing_types?: string[] | null
          /** @description Confirms what the theme hides: the `search` of the complete list in the last answer. */
          hide_blocks?: string | null
        }
      }
    }
    responses: {
      /** @description Settings saved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              settings?: {
                site_name?: string
                site_preview_url?: string
                default_locale?: string
                default_per_page?: number
                max_per_page?: number
                cache_ttl?: number
                scheduler_enabled?: boolean
                webhooks_enabled?: boolean
                search_enabled?: boolean
                homepage_entry?: string
                site_logo?: string
                admin_url?: string
                /** @description Content types with public listings/archives. */
                listing_types?: string[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Nothing was saved. Either a theme or content is being changed just now: try again. Or the server has to be put right first, and the message says how. Or `error.details.code` is `CONTENT_WOULD_DISAPPEAR`, and `error.details.loss` is what the chosen theme would hide, as the content-loss routes answer it: go on with its `search` until it is complete, then send the same settings with it as `hide_blocks`. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid value (non-positive page size, max < default, …). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloSettingsPaymentsShow: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  thalloSettingsPaymentsUpdate: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminStyleclasses: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The site's style classes. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              generation?: number
              style_classes?: {
                id?: string
                version?: number
                name?: string
                description?: string | null
                style?: unknown[]
                archived?: boolean
                archived_at?: string | null
                locked_by_job?: string | null
                created_at?: string | null
                updated_at?: string | null
              }[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminStyleclasses: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "style": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          name: string
          description?: string | null
          style?: unknown[]
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Style class created. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              style_class?: {
                id?: string
                version?: number
                name?: string
                description?: string | null
                style?: unknown[]
                archived?: boolean
                archived_at?: string | null
                locked_by_job?: string | null
                created_at?: string | null
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Name taken or invalid style. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminStyleclassesById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The style class. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              style_class?: {
                id?: string
                version?: number
                name?: string
                description?: string | null
                style?: unknown[]
                archived?: boolean
                archived_at?: string | null
                locked_by_job?: string | null
                created_at?: string | null
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown id. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminStyleclassesById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Style class archived or deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              style_class?: {
                id?: string
                version?: number
                name?: string
                description?: string | null
                style?: unknown[]
                archived?: boolean
                archived_at?: string | null
                locked_by_job?: string | null
                created_at?: string | null
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown id. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Locked or referenced. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminStyleclassesById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "version": 50,
         *       "name": "Jane",
         *       "description": "A short description.",
         *       "style": "example",
         *       "palette_through": 50
         *     }
         */
        'application/json': {
          version: number
          name?: string | null
          description?: string | null
          style?: unknown[] | null
          palette_through?: number | null
        }
      }
    }
    responses: {
      /** @description Style class updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              style_class?: {
                id?: string
                version?: number
                name?: string
                description?: string | null
                style?: unknown[]
                archived?: boolean
                archived_at?: string | null
                locked_by_job?: string | null
                created_at?: string | null
                updated_at?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown id. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Stale version or locked. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Name taken or invalid style. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminStyleclassesByIdJobs: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "kind": "example"
         *     }
         */
        'application/json': {
          /**
           * @description `detach` (appearance-preserving) or `remove` (changes how pages look).
           * @enum {string}
           */
          kind: 'detach' | 'remove'
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job queued. */
      202: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              id?: string
              class_id?: string
              class_version?: number
              kind?: string
              status?: string
              passes?: number
              work_items_total?: number
              work_items_done?: number
              work_items_failed?: number
              failure_report?: unknown[]
              created_at?: string | null
              finished_at?: string | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown id. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A job is already active. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminStyleclassesByIdJobsByJob: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
        job: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The job with its progress. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              id?: string
              class_id?: string
              class_version?: number
              kind?: string
              status?: string
              passes?: number
              work_items_total?: number
              work_items_done?: number
              work_items_failed?: number
              failure_report?: unknown[]
              created_at?: string | null
              finished_at?: string | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown job. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminStyleclassesByIdUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Usage counts. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              references?: number
              by_source?: unknown[]
              active?: number
              dormant?: number
              properties?: unknown[]
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown id. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminUisettingsRolesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The settings; empty when nothing is set. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such role or user. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminUisettingsRolesByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "menus": "example",
         *       "landing": "example"
         *     }
         */
        'application/json': {
          menus?: unknown[]
          landing?: string | null
        }
      }
    }
    responses: {
      /** @description Saved; the settings. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such role or user. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A path that is not an admin path, or a state a role cannot have. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminUisettingsUsersByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The settings; empty when nothing is set. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such role or user. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminUisettingsUsersByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "menus": "example",
         *       "landing": "example"
         *     }
         */
        'application/json': {
          menus?: unknown[]
          landing?: string | null
        }
      }
    }
    responses: {
      /** @description Saved; the settings. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such role or user. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A path that is not an admin path, or a state a role cannot have. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminUpdatestatus: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Update status. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              update?: {
                current?: string | null
                latest?: string | null
                available?: boolean
                development?: boolean
                enabled?: boolean
                checkedAt?: string | null
                notesUrl?: string
                failedAt?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminUpdatestatusCheck: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Update status after the check. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              update?: {
                current?: string | null
                latest?: string | null
                available?: boolean
                development?: boolean
                enabled?: boolean
                checkedAt?: string | null
                notesUrl?: string
                failedAt?: string | null
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Too Many Requests. */
      429: {
        headers: {
          /** @description Seconds to wait before retrying. */
          'Retry-After'?: number
          /** @description Request quota for the current window. */
          'X-RateLimit-Limit'?: number
          /** @description Requests remaining in the current window. */
          'X-RateLimit-Remaining'?: number
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminUsers: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "username": "example",
         *       "email": "user@example.com",
         *       "password": "example",
         *       "first_name": "Jane",
         *       "last_name": "Doe",
         *       "role_slugs": "example"
         *     }
         */
        'application/json': {
          username: string
          /** Format: email */
          email: string
          password: string
          first_name?: string | null
          last_name?: string | null
          role_slugs?: unknown[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description User created; returns the new `uuid`. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Authentication required */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing the users.create permission */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (invalid email/username/password, or username/email already taken). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminUsersAssignableroles: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Roles the caller may assign and protected target roles. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminUsersByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description User deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Authentication required */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing the users.delete permission */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description No user with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description You attempted to delete your own account. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminUsersByUuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "username": "example",
         *       "email": "user@example.com",
         *       "status": "example",
         *       "first_name": "Jane",
         *       "last_name": "Doe",
         *       "role_slugs": "example"
         *     }
         */
        'application/json': {
          username?: string | null
          /** Format: email */
          email?: string | null
          status?: string | null
          first_name?: string | null
          last_name?: string | null
          role_slugs?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description User updated. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Authentication required */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing the users.edit permission */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description No user with that UUID. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed (invalid email/username, or the new username/email is already taken). */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWebhooksDeliveries: {
    parameters: {
      query?: {
        /** @description Filter by status (pending|delivered|failed|retrying). */
        status?: string
        /** @description Filter by subscription UUID. */
        subscription?: string
        /** @description Page number (default 1). */
        page?: number
        /** @description Items per page (default 25, max 100). */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deliveries page. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              deliveries?: unknown[]
              pagination?: {
                current_page?: number
                per_page?: number
                total?: number
                total_pages?: number
              } | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWebhooksDeliveriesById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Delivery with payload + response. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string
              event?: string
              status?: string
              attempts?: number
              response_code?: number | null
              delivered_at?: string | null
              next_retry_at?: string | null
              created_at?: string | null
              payload?: unknown[] | null
              response_body?: string | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such delivery. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWebhooksDeliveriesByIdRetry: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Delivery re-queued. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Delivery is not in a retryable state. */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such delivery. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWebhooksSubscriptions: {
    parameters: {
      query?: {
        /** @description When true, return only active subscriptions. */
        active?: boolean
        /** @description `none`, or a workspace uuid. */
        workspace?: string
        /** @description Page number (default 1). */
        page?: number
        /** @description Items per page (default 25, max 100). */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Subscriptions page. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              subscriptions?: unknown[]
              pagination?: {
                current_page?: number
                per_page?: number
                total?: number
                total_pages?: number
              } | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWebhooksSubscriptions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          url?: string
          events?: unknown[]
          metadata?: unknown[] | null
          workspace_uuid?: string | null
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Created subscription + signing secret. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string
              url?: string
              events?: unknown[]
              is_active?: boolean
              metadata?: unknown[] | null
              binding?: {
                type?: string
                id?: string
              } | null
              created_at?: string | null
              updated_at?: string | null
              secret?: string
            }
          }
        }
      }
      /** @description Invalid URL or events. */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Binding to a workspace needs tenancy.manage, or another workspace was named. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A raw binding, or an unknown or inactive workspace, or workspaces are off. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWebhooksSubscriptionsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Subscription, with `workspace` when bound to one. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string
              url?: string
              events?: unknown[]
              is_active?: boolean
              metadata?: unknown[] | null
              binding?: {
                type?: string
                id?: string
              } | null
              workspace?: {
                uuid?: string
                name?: string | null
                status?: string
              } | null
              created_at?: string | null
              updated_at?: string | null
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminWebhooksSubscriptionsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminWebhooksSubscriptionsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          url?: string | null
          events?: unknown[] | null
          is_active?: boolean | null
          metadata?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Updated subscription. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string
              url?: string
              events?: unknown[]
              is_active?: boolean
              metadata?: unknown[] | null
              binding?: {
                type?: string
                id?: string
              } | null
              created_at?: string | null
              updated_at?: string | null
            }
          }
        }
      }
      /** @description Invalid URL or events. */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The body tries to change the binding. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWebhooksSubscriptionsByIdRotatesecret: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description New signing secret. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWebhooksSubscriptionsByIdStats: {
    parameters: {
      query?: {
        /** @description Window in days (default 30). */
        days?: number
      }
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Delivery statistics. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string
              period_days?: number
              total_deliveries?: number
              delivered?: number
              failed?: number
              pending?: number
              success_rate?: number
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWebhooksSubscriptionsByIdTest: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Endpoint accepted the test. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such subscription. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Endpoint rejected or failed the test. */
      502: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
    }
  }
  getV1AdminWorkflowEntriesByUuidByLocale: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description State row (draft default) + recent history; `can_bypass` is whether the requesting user holds workflow.bypass for the locale. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWorkflowEntriesByUuidByLocaleApprove: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The review state after the transition. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Self-review blocked. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Illegal transition from the current state. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWorkflowEntriesByUuidByLocaleRequestchanges: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The review state after the transition. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Illegal transition from the current state. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description A note is required. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWorkflowEntriesByUuidByLocaleSubmit: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The review state after the transition. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unknown entry/locale (no draft). */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Illegal transition from the current state. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminWorkflowEntriesByUuidByLocaleWithdraw: {
    parameters: {
      query?: never
      header?: never
      path: {
        uuid: string
        locale: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The review state after the transition. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Only the submitter or a reviewer may withdraw. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Illegal transition from the current state. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminWorkflowQueue: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Paginated in-review items enriched with draft summaries. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminRenderAppearancefingerprint: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The fingerprint. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              appearance_fingerprint?: string
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFonts: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The typefaces. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminFonts: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "fallback": "example",
         *       "blob_uuids": "example"
         *     }
         */
        'application/json': {
          /** @description The family's display name (never written into CSS). */
          name?: string
          /** @description One of sans-serif, serif, monospace, cursive, system-ui. */
          fallback?: string
          /** @description Media library uuids of the family's `.woff2` files; each is read for its faces. */
          blob_uuids?: unknown[]
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The family. */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A file could not be read, or the name or fallback is missing. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminFontsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  patchV1AdminFontsById: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "name": "Jane",
         *       "fallback": "example"
         *     }
         */
        'application/json': {
          name?: string | null
          fallback?: string | null
        }
      }
    }
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminFontsByIdFaces: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: {
      content: {
        /**
         * @example {
         *       "blob_uuid": "example"
         *     }
         */
        'application/json': {
          blob_uuid?: string
        }
      }
    }
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminFontsByIdFacesByBlobuuid: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
        blob_uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminFontsByIdPermanent: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Deleted. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminFontsByIdReadagain: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminFontsByIdRestore: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The family. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFontsByIdUsage: {
    parameters: {
      query?: never
      header?: never
      path: {
        id: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The usage. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminFontsUsagecounts: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The counts, by family ID. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminUpdatesPreflight: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Update preflight. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              preflight?: {
                ready?: boolean
                current?: string | null
                target?: string | null
                reasons?: unknown[]
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminUpdates: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        /**
         * @example {
         *       "target": "example"
         *     }
         */
        'application/json': {
          target: string
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Update requested. */
      202: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              update?: {
                id?: string
                token?: string
              }
            }
          }
        }
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Validation failed */
      422: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            /** @example false */
            success: boolean
            message: string
            errors: {
              [key: string]: string[]
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminUpdatesCurrent: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Update cancelled. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminDocssync: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The docs sync state. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminDocssyncRun: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The run, queued. */
      202: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A sync is running, there is no source, or the source just changed. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown mode. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getV1AdminDocssyncRunsByRun: {
    parameters: {
      query?: never
      header?: never
      path: {
        run: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The run, with each page and what happened to it. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description No such run. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminDocssyncRunsByRunCancel: {
    parameters: {
      query?: never
      header?: never
      path: {
        run: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description `finished`: whether it is over now; `outcome` when it is. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postV1AdminDocssyncRunsByRunRelease: {
    parameters: {
      query?: never
      header?: never
      path: {
        run: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description `released`: false while its attempt is still working. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  putV1AdminDocssyncSource: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Saved. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A sync is running. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description The source, or GitHub, refused it; the message names the field. */
      422: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  deleteV1AdminDocssyncSource: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Removed; pages already imported stay. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description A sync is running. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
}
