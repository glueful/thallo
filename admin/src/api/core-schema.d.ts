export interface paths {
  '/_account/session': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Session */
    get: operations['accountSession']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_forms/submit': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_forms/submit */
    post: operations['postFormsSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_preview/exit': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_preview/exit */
    get: operations['getPreviewExit']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/blocks/add-to-cart': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_shop/blocks/add-to-cart */
    get: operations['getShopBlocksAddtocart']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/blocks/featured-product': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_shop/blocks/featured-product */
    get: operations['getShopBlocksFeaturedproduct']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/cart': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_shop/cart */
    get: operations['getShopCart']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/cart/add': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/cart/add */
    post: operations['postShopCartAdd']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/cart/discount': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/cart/discount */
    post: operations['postShopCartDiscount']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/cart/remove': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/cart/remove */
    post: operations['postShopCartRemove']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/cart/update': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/cart/update */
    post: operations['postShopCartUpdate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/checkout/place': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/checkout/place */
    post: operations['postShopCheckoutPlace']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/checkout/quote': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /_shop/checkout/quote */
    post: operations['postShopCheckoutQuote']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_shop/wishlist/items': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_shop/wishlist/items */
    get: operations['getShopWishlistItems']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_thallo/account/{file}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Asset */
    get: operations['accountAsset']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_thallo/layers.css': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_thallo/layers.css */
    get: operations['getThalloLayerscss']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_thallo/preview-assets/{token}/{path}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_thallo/preview-assets/{token}/{path} */
    get: operations['getThalloPreviewassetsByTokenByPath']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_thallo/runtime/{file}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_thallo/runtime/{file} */
    get: operations['getThalloRuntimeByFile']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/_thallo/shop/{file}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /_thallo/shop/{file} */
    get: operations['getThalloShopByFile']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Dashboard */
    get: operations['accountDashboard']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/forgot-password': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Forgot */
    get: operations['accountForgot']
    put?: never
    /** Account Forgot Submit */
    post: operations['accountForgotSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/login': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Login */
    get: operations['accountLogin']
    put?: never
    /** Account Login Submit */
    post: operations['accountLoginSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/login/verify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Login Verify */
    get: operations['accountLoginVerify']
    put?: never
    /** Account Login Verify Submit */
    post: operations['accountLoginVerifySubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/logout': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Account Logout */
    post: operations['accountLogout']
    delete?: never
    options?: never
    head?: never
    patch?: never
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
    /** Account Profile Password */
    post: operations['accountProfilePassword']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/profile': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Profile */
    get: operations['accountProfile']
    put?: never
    /** Account Profile Name */
    post: operations['accountProfileName']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/register': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Register */
    get: operations['accountRegister']
    put?: never
    /** Account Register Submit */
    post: operations['accountRegisterSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/resend': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Account Resend */
    post: operations['accountResend']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/reset-password': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Reset */
    get: operations['accountReset']
    put?: never
    /** Account Reset Submit */
    post: operations['accountResetSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/verify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Verify */
    get: operations['accountVerify']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/verify-reset': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Account Verify Reset */
    get: operations['accountVerifyReset']
    put?: never
    /** Account Verify Reset Submit */
    post: operations['accountVerifyResetSubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/account/verify/{intentUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Account Verify Submit */
    post: operations['accountVerifySubmit']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/admin/config': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Admin SPA runtime config
     * @description Unauthenticated bootstrap config the admin SPA fetches at startup: `apiBase`, `sitePreviewUrl`, `defaultLocale`, and whether first-run setup has completed (`installed`). A plain JSON document (no `data` envelope) so one compiled bundle works across installs.
     */
    get: operations['getAdminConfig']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/admin/setup': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * First-run web setup
     * @description Unauthenticated, self-locking first-run setup: creates the first admin and writes site settings. Returns 409 forever once the instance is installed — a second "first" admin can never be created.
     */
    post: operations['postAdminSetup']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/audit-logs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List audit log
     * @description Returns the normalized, append-only audit trail filtered + paginated (newest first). Filters (all optional query params): `actor` (actor_uuid), `action`, `category`, `target_type`, `target_uuid`, `from`/`to` (ISO/datetime bounds on occurred_at), `page`, `per_page` (1-100, default 25). Requires the `audit.view` permission.
     */
    get: operations['getAuditlogs']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/audit-logs/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get audit log entry
     * @description Returns a single audit row by its uuid. Requires the `audit.view` permission.
     */
    get: operations['getAuditlogsByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/cart': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /cart */
    get: operations['getCart']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout */
    get: operations['getCheckout']
    put?: never
    /** POST /checkout */
    post: operations['postCheckout']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/cancel/{ref}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/cancel/{ref} */
    get: operations['getCheckoutCancelByRef']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/confirmation/{ref}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/confirmation/{ref} */
    get: operations['getCheckoutConfirmationByRef']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/pay/cancel/{linkUuid}/{signature}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/pay/cancel/{linkUuid}/{signature} */
    get: operations['getCheckoutPayCancelByLinkuuidBySignature']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/pay/return/{linkUuid}/{signature}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/pay/return/{linkUuid}/{signature} */
    get: operations['getCheckoutPayReturnByLinkuuidBySignature']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/pay/{token}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/pay/{token} */
    get: operations['getCheckoutPayByToken']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/pay/{token}/initiate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /checkout/pay/{token}/initiate */
    post: operations['postCheckoutPayByTokenInitiate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/checkout/return/{ref}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /checkout/return/{ref} */
    get: operations['getCheckoutReturnByRef']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/account/addresses': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the authenticated user's saved addresses */
    get: operations['getCommerceAccountAddresses']
    put?: never
    /** Create a saved address */
    post: operations['postCommerceAccountAddresses']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/account/addresses/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Delete a saved address */
    delete: operations['deleteCommerceAccountAddressesByUuid']
    options?: never
    head?: never
    /** Update a saved address */
    patch: operations['patchCommerceAccountAddressesByUuid']
    trace?: never
  }
  '/commerce/account/wishlist': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the authenticated user's wishlist */
    get: operations['getCommerceAccountWishlist']
    put?: never
    /** Save a product to the wishlist */
    post: operations['postCommerceAccountWishlist']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/account/wishlist/import': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Merge a device-local wishlist into the account */
    post: operations['postCommerceAccountWishlistImport']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/account/wishlist/{productUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Remove a product from the wishlist */
    delete: operations['deleteCommerceAccountWishlistByProductuuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/addons/{uuid}': {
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
    delete: operations['deleteCommerceAdminAddonsByUuid']
    options?: never
    head?: never
    /** Update an add-on definition */
    patch: operations['patchCommerceAdminAddonsByUuid']
    trace?: never
  }
  '/commerce/admin/attribute-values/{uuid}': {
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
    delete: operations['deleteCommerceAdminAttributevaluesByUuid']
    options?: never
    head?: never
    /** Update an attribute value */
    patch: operations['patchCommerceAdminAttributevaluesByUuid']
    trace?: never
  }
  '/commerce/admin/attributes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List attributes */
    get: operations['getCommerceAdminAttributes']
    put?: never
    /** Create an attribute */
    post: operations['postCommerceAdminAttributes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/attributes/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an attribute */
    get: operations['getCommerceAdminAttributesByUuid']
    put?: never
    post?: never
    /** Delete an attribute */
    delete: operations['deleteCommerceAdminAttributesByUuid']
    options?: never
    head?: never
    /** Update an attribute */
    patch: operations['patchCommerceAdminAttributesByUuid']
    trace?: never
  }
  '/commerce/admin/attributes/{uuid}/values': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Create an attribute value */
    post: operations['postCommerceAdminAttributesByUuidValues']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/categories': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List categories */
    get: operations['getCommerceAdminCategories']
    put?: never
    /** Create a category */
    post: operations['postCommerceAdminCategories']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/categories/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a category */
    get: operations['getCommerceAdminCategoriesByUuid']
    put?: never
    post?: never
    /** Delete a category */
    delete: operations['deleteCommerceAdminCategoriesByUuid']
    options?: never
    head?: never
    /** Update a category */
    patch: operations['patchCommerceAdminCategoriesByUuid']
    trace?: never
  }
  '/commerce/admin/customers': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List customers aggregated from orders */
    get: operations['getCommerceAdminCustomers']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/customers/{key}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a customer aggregate and recent orders */
    get: operations['getCommerceAdminCustomersByKey']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/discounts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List discounts */
    get: operations['getCommerceAdminDiscounts']
    put?: never
    /** Create a discount */
    post: operations['postCommerceAdminDiscounts']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/discounts/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a discount */
    get: operations['getCommerceAdminDiscountsByUuid']
    put?: never
    post?: never
    /** Delete a discount */
    delete: operations['deleteCommerceAdminDiscountsByUuid']
    options?: never
    head?: never
    /** Update a discount */
    patch: operations['patchCommerceAdminDiscountsByUuid']
    trace?: never
  }
  '/commerce/admin/downloads/{uuid}': {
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
    delete: operations['deleteCommerceAdminDownloadsByUuid']
    options?: never
    head?: never
    /** Update a download definition */
    patch: operations['patchCommerceAdminDownloadsByUuid']
    trace?: never
  }
  '/commerce/admin/grants/{uuid}/refund-access-override': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Set a refund-access override for a grant */
    put: operations['putCommerceAdminGrantsByUuidRefundaccessoverride']
    post?: never
    /** Clear a grant refund-access override */
    delete: operations['deleteCommerceAdminGrantsByUuidRefundaccessoverride']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/grants/{uuid}/revoke': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Revoke a digital-download grant */
    post: operations['postCommerceAdminGrantsByUuidRevoke']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/locations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List stock locations */
    get: operations['getCommerceAdminLocations']
    put?: never
    /**
     * Create a stock location
     * @description A tenant's first location is always its default (Main / MAIN), created on demand; a location created here is never the default. Use the default endpoint to move it.
     */
    post: operations['postCommerceAdminLocations']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/locations/{uuid}': {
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
    get: operations['getCommerceAdminLocationsByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Update a stock location */
    patch: operations['patchCommerceAdminLocationsByUuid']
    trace?: never
  }
  '/commerce/admin/locations/{uuid}/archive': {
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
    post: operations['postCommerceAdminLocationsByUuidArchive']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/locations/{uuid}/default': {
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
    post: operations['postCommerceAdminLocationsByUuidDefault']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/locations/{uuid}/unarchive': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Unarchive a stock location */
    post: operations['postCommerceAdminLocationsByUuidUnarchive']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/media/{uuid}': {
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
    delete: operations['deleteCommerceAdminMediaByUuid']
    options?: never
    head?: never
    /** Update product media */
    patch: operations['patchCommerceAdminMediaByUuid']
    trace?: never
  }
  '/commerce/admin/orders': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List orders */
    get: operations['getCommerceAdminOrders']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/drafts': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List draft orders */
    get: operations['getCommerceAdminOrdersDrafts']
    put?: never
    /** Create a draft order */
    post: operations['postCommerceAdminOrdersDrafts']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a draft order */
    get: operations['getCommerceAdminOrdersDraftsByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    /** Update a draft order */
    patch: operations['patchCommerceAdminOrdersDraftsByUuid']
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Cancel a draft order */
    post: operations['postCommerceAdminOrdersDraftsByUuidCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}/finalize': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Finalize a draft order */
    post: operations['postCommerceAdminOrdersDraftsByUuidFinalize']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}/lines': {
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
    post: operations['postCommerceAdminOrdersDraftsByUuidLines']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}/lines/{lineUuid}': {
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
    delete: operations['deleteCommerceAdminOrdersDraftsByUuidLinesByLineuuid']
    options?: never
    head?: never
    /**
     * Update a draft order line
     * @description Optional `operation_id` (1-64 of letters, digits, `.`, `_`, `:`, `-`) makes the request apply once per draft: the first request with an ID is applied and recorded with it, and the response carries `operation: {id, line_uuid, replayed: false}`. A repeat with the same ID and the same change changes nothing and returns the current draft with `replayed: true` (200), even when it carries a now-stale `expected_revision` or the line was since removed. The same ID with a different change is a 409 with `conflict: operation_id`. A request refused by `expected_revision` records nothing, so the same ID can be sent again.
     */
    patch: operations['patchCommerceAdminOrdersDraftsByUuidLinesByLineuuid']
    trace?: never
  }
  '/commerce/admin/orders/drafts/{uuid}/recalculate': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Recalculate a draft order */
    post: operations['postCommerceAdminOrdersDraftsByUuidRecalculate']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order */
    get: operations['getCommerceAdminOrdersByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/artifact': {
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
    delete: operations['deleteCommerceAdminOrdersByUuidArtifact']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Cancel an order */
    post: operations['postCommerceAdminOrdersByUuidCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/fulfill': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Fulfill an order */
    post: operations['postCommerceAdminOrdersByUuidFulfill']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/invoice-data': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get invoice data for an order */
    get: operations['getCommerceAdminOrdersByUuidInvoicedata']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/mark-paid': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Mark an order paid */
    post: operations['postCommerceAdminOrdersByUuidMarkpaid']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/notes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order's notes */
    get: operations['getCommerceAdminOrdersByUuidNotes']
    put?: never
    /** Add a note to an order */
    post: operations['postCommerceAdminOrdersByUuidNotes']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/payment-link': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order's payment link state */
    get: operations['getCommerceAdminOrdersByUuidPaymentlink']
    put?: never
    /** Create a payment link for an order */
    post: operations['postCommerceAdminOrdersByUuidPaymentlink']
    /** Revoke an order's payment link */
    delete: operations['deleteCommerceAdminOrdersByUuidPaymentlink']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/orders/{uuid}/refunds': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List refunds for an order */
    get: operations['getCommerceAdminOrdersByUuidRefunds']
    put?: never
    /**
     * Issue an order refund
     * @description Requires an Idempotency-Key header. Omitting `amount` refunds the remaining balance. Each line returns `quantity` units (0 for a money-only line) and must stay within the order line's quantity less the units on that line's earlier non-failed refunds. When lines are sent, the amount not assigned to them must not exceed the order's shipping less what earlier refunds left unassigned; a refund with no lines, or on a marketplace-partitioned order (whose unassigned part is marketplace-funded), is not bound by this. Top-level `restock` is the default for every line; a line may set its own `restock` (boolean). A restocking line needs quantity greater than zero, and `restock: true` with no lines is refused.
     */
    post: operations['postCommerceAdminOrdersByUuidRefunds']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List products */
    get: operations['getCommerceAdminProducts']
    put?: never
    /** Create a product */
    post: operations['postCommerceAdminProducts']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/bulk-status': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk update product status */
    post: operations['postCommerceAdminProductsBulkstatus']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a product */
    get: operations['getCommerceAdminProductsByUuid']
    put?: never
    post?: never
    /** Delete a product */
    delete: operations['deleteCommerceAdminProductsByUuid']
    options?: never
    head?: never
    /** Update a product */
    patch: operations['patchCommerceAdminProductsByUuid']
    trace?: never
  }
  '/commerce/admin/products/{uuid}/addons': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List add-on definitions for a product */
    get: operations['getCommerceAdminProductsByUuidAddons']
    put?: never
    /** Create an add-on definition for a product */
    post: operations['postCommerceAdminProductsByUuidAddons']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/attributes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the attributes attached to a product */
    get: operations['getCommerceAdminProductsByUuidAttributes']
    /** Set the attributes attached to a product */
    put: operations['putCommerceAdminProductsByUuidAttributes']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/categories': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the categories attached to a product */
    get: operations['getCommerceAdminProductsByUuidCategories']
    /** Set the categories attached to a product */
    put: operations['putCommerceAdminProductsByUuidCategories']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/children': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the children attached to a grouped product */
    get: operations['getCommerceAdminProductsByUuidChildren']
    /** Set the children attached to a grouped product */
    put: operations['putCommerceAdminProductsByUuidChildren']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/media': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the media attached to a product */
    get: operations['getCommerceAdminProductsByUuidMedia']
    put?: never
    /** Attach media to a product */
    post: operations['postCommerceAdminProductsByUuidMedia']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/media/order': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Reorder product media */
    put: operations['putCommerceAdminProductsByUuidMediaOrder']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/orders': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Recent orders and windowed activity for a product */
    get: operations['getCommerceAdminProductsByUuidOrders']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/stock': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the stock levels for a product's variants */
    get: operations['getCommerceAdminProductsByUuidStock']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/tags': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List the tags attached to a product */
    get: operations['getCommerceAdminProductsByUuidTags']
    /** Set the tags attached to a product */
    put: operations['putCommerceAdminProductsByUuidTags']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/products/{uuid}/variants': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Create a product variant */
    post: operations['postCommerceAdminProductsByUuidVariants']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/refunds': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List refunds across orders */
    get: operations['getCommerceAdminRefunds']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/refunds/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a refund */
    get: operations['getCommerceAdminRefundsByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reports/customers': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Customers report: new vs returning customer counts over a date window */
    get: operations['getCommerceAdminReportsCustomers']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reports/products': {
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
    get: operations['getCommerceAdminReportsProducts']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reports/sales': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Sales report: gross/net revenue, refunds, and AOV over a date window */
    get: operations['getCommerceAdminReportsSales']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reports/stock': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Stock report: point-in-time out-of-stock and low-stock variants */
    get: operations['getCommerceAdminReportsStock']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reviews': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List reviews */
    get: operations['getCommerceAdminReviews']
    put?: never
    /** Create a review */
    post: operations['postCommerceAdminReviews']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reviews/bulk': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk moderate reviews */
    post: operations['postCommerceAdminReviewsBulk']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reviews/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a review */
    get: operations['getCommerceAdminReviewsByUuid']
    put?: never
    post?: never
    /** Delete a review */
    delete: operations['deleteCommerceAdminReviewsByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reviews/{uuid}/approve': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Approve a review */
    post: operations['postCommerceAdminReviewsByUuidApprove']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/reviews/{uuid}/spam': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Mark a review as spam */
    post: operations['postCommerceAdminReviewsByUuidSpam']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/shipping/classes': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List shipping classes */
    get: operations['getCommerceAdminShippingClasses']
    put?: never
    /** Create a shipping class */
    post: operations['postCommerceAdminShippingClasses']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/shipping/classes/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping class */
    get: operations['getCommerceAdminShippingClassesByUuid']
    put?: never
    post?: never
    /** Delete a shipping class */
    delete: operations['deleteCommerceAdminShippingClassesByUuid']
    options?: never
    head?: never
    /** Update a shipping class */
    patch: operations['patchCommerceAdminShippingClassesByUuid']
    trace?: never
  }
  '/commerce/admin/shipping/methods/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping method */
    get: operations['getCommerceAdminShippingMethodsByUuid']
    put?: never
    post?: never
    /** Delete a shipping method */
    delete: operations['deleteCommerceAdminShippingMethodsByUuid']
    options?: never
    head?: never
    /** Update a shipping method */
    patch: operations['patchCommerceAdminShippingMethodsByUuid']
    trace?: never
  }
  '/commerce/admin/shipping/zones': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List shipping zones */
    get: operations['getCommerceAdminShippingZones']
    put?: never
    /** Create a shipping zone */
    post: operations['postCommerceAdminShippingZones']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/shipping/zones/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a shipping zone */
    get: operations['getCommerceAdminShippingZonesByUuid']
    put?: never
    post?: never
    /** Delete a shipping zone */
    delete: operations['deleteCommerceAdminShippingZonesByUuid']
    options?: never
    head?: never
    /** Update a shipping zone */
    patch: operations['patchCommerceAdminShippingZonesByUuid']
    trace?: never
  }
  '/commerce/admin/shipping/zones/{uuid}/locations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** Replace a shipping zone's locations */
    put: operations['putCommerceAdminShippingZonesByUuidLocations']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/shipping/zones/{uuid}/methods': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List a shipping zone's methods */
    get: operations['getCommerceAdminShippingZonesByUuidMethods']
    put?: never
    /** Create a shipping method */
    post: operations['postCommerceAdminShippingZonesByUuidMethods']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/stock/movements': {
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
    get: operations['getCommerceAdminStockMovements']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/stock/write-offs': {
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
    get: operations['getCommerceAdminStockWriteoffs']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/stock/transfers': {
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
    post: operations['postCommerceAdminStockTransfers']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/stock/transfers/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a stock transfer */
    get: operations['getCommerceAdminStockTransfersByUuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/stock/{variantUuid}/adjust': {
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
    post: operations['postCommerceAdminStockByVariantuuidAdjust']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/tags': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List tags */
    get: operations['getCommerceAdminTags']
    put?: never
    /** Create a tag */
    post: operations['postCommerceAdminTags']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/tags/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a tag */
    get: operations['getCommerceAdminTagsByUuid']
    put?: never
    post?: never
    /** Delete a tag */
    delete: operations['deleteCommerceAdminTagsByUuid']
    options?: never
    head?: never
    /** Rename a tag */
    patch: operations['patchCommerceAdminTagsByUuid']
    trace?: never
  }
  '/commerce/admin/tax/rates': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List tax rates */
    get: operations['getCommerceAdminTaxRates']
    put?: never
    /** Create a tax rate */
    post: operations['postCommerceAdminTaxRates']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/tax/rates/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a tax rate */
    get: operations['getCommerceAdminTaxRatesByUuid']
    put?: never
    post?: never
    /** Delete a tax rate */
    delete: operations['deleteCommerceAdminTaxRatesByUuid']
    options?: never
    head?: never
    /** Update a tax rate */
    patch: operations['patchCommerceAdminTaxRatesByUuid']
    trace?: never
  }
  '/commerce/admin/variants/bulk-price': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk update variant prices */
    post: operations['postCommerceAdminVariantsBulkprice']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/variants/lookup': {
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
    get: operations['getCommerceAdminVariantsLookup']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/admin/variants/{uuid}': {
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
    patch: operations['patchCommerceAdminVariantsByUuid']
    trace?: never
  }
  '/commerce/admin/variants/{uuid}/downloads': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List downloads for a variant */
    get: operations['getCommerceAdminVariantsByUuidDownloads']
    put?: never
    /** Attach a download to a digital variant */
    post: operations['postCommerceAdminVariantsByUuidDownloads']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/cart': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get the current cart */
    get: operations['getCommerceCart']
    put?: never
    /** Create a cart */
    post: operations['postCommerceCart']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/cart/discount': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Apply a discount code to the current cart */
    post: operations['postCommerceCartDiscount']
    /** Remove the current cart discount */
    delete: operations['deleteCommerceCartDiscount']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/cart/lines': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Add a line to the current cart */
    post: operations['postCommerceCartLines']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/cart/lines/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    post?: never
    /** Remove a cart line */
    delete: operations['deleteCommerceCartLinesByUuid']
    options?: never
    head?: never
    /** Update a cart line quantity */
    patch: operations['patchCommerceCartLinesByUuid']
    trace?: never
  }
  '/commerce/categories': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List categories as a public tree */
    get: operations['commerceCategoriesIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/checkout': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Place an order from the current cart */
    post: operations['postCommerceCheckout']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/checkout/quote': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Quote checkout totals */
    post: operations['postCommerceCheckoutQuote']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/downloads/{token}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Redeem a digital-download email link */
    get: operations['getCommerceDownloadsByToken']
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
    /** List the authenticated user orders */
    get: operations['getCommerceOrders']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{number}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an order by number */
    get: operations['getCommerceOrdersByNumber']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{number}/downloads': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List digital-download grants for an order */
    get: operations['getCommerceOrdersByNumberDownloads']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{number}/downloads/{grantUuid}/url': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Mint a signed download URL for an order grant */
    post: operations['postCommerceOrdersByNumberDownloadsByGrantuuidUrl']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/orders/{number}/payment': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Retry payment for an order */
    post: operations['postCommerceOrdersByNumberPayment']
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
    /** List active products */
    get: operations['commerceProductsIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get an active product by slug */
    get: operations['commerceProductsShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/commerce/products/{slug}/reviews': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List approved reviews for a product */
    get: operations['commerceProductsReviewsIndex']
    put?: never
    /** Submit a product review */
    post: operations['commerceProductsReviewsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/email/settings': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /email/settings */
    get: operations['getEmailSettings']
    /** PUT /email/settings */
    put: operations['putEmailSettings']
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/email/settings/test': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /email/settings/test */
    post: operations['postEmailSettingsTest']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/email/templates': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /email/templates */
    get: operations['getEmailTemplates']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/email/templates/{key}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    /** PUT /email/templates/{key} */
    put: operations['putEmailTemplatesByKey']
    post?: never
    /** DELETE /email/templates/{key} */
    delete: operations['deleteEmailTemplatesByKey']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/email/templates/{key}/test': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /email/templates/{key}/test */
    post: operations['postEmailTemplatesByKeyTest']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/export': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Export Translation Catalog
     * @description Exports persisted translations as a JSON catalog, optionally filtered by locale and domain. Requires the `i18n.export` permission.
     */
    get: operations['i18nExport']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/import': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Import Translation Catalog
     * @description Imports an inline JSON catalog and upserts each row into the translation store. The `catalog` value is either a list of rows or an object with a `translations` list; each row carries `domain`, `locale`, `key`, and `value` (max 65,535 bytes). Server-side file imports are CLI-only. Body: `catalog` (required; catalog object or array of translation rows). Requires the `i18n.import` permission.
     */
    post: operations['i18nImport']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/locales': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Locales
     * @description Lists all stored locales ordered by code, including disabled ones. Requires the `i18n.view` permission.
     */
    get: operations['i18nLocalesIndex']
    put?: never
    /**
     * Create Locale
     * @description Creates a stored locale. The first stored locale is forced to enabled/default. Setting `is_default` clears the previous default. Missing/malformed fields, a duplicate `code`, or a `fallback_locale` that would create a fallback cycle are rejected with 422. Body: `code` (required), `name` (required), `native_name`, `enabled`, `is_default`, `fallback_locale`, `direction` (ltr|rtl), `region`. Requires the `i18n.manage` permission.
     */
    post: operations['i18nLocalesStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/locales/{code}': {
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
     * Update Locale
     * @description Partially updates a stored locale by code. All body fields are optional; `fallback_locale` is cycle-checked, `is_default: true` clears the previous default, and the only stored default locale cannot be cleared or disabled. Body: `name`, `native_name`, `enabled`, `is_default`, `fallback_locale`, `direction` (ltr|rtl), `region`. Requires the `i18n.manage` permission.
     */
    patch: operations['i18nLocalesUpdate']
    trace?: never
  }
  '/i18n/missing': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Missing Translations
     * @description Lists recorded missing translation keys with hit counts, most recently seen first. Rows only accumulate while `i18n.missing_tracking` is enabled. Requires the `i18n.view` permission.
     */
    get: operations['i18nMissingIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/translations': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Translations
     * @description Lists persisted translations ordered by key, optionally filtered by locale and domain. Requires the `i18n.view` permission.
     */
    get: operations['i18nTranslationsIndex']
    put?: never
    /**
     * Create or Update Translation
     * @description Upserts a translation on its `(domain, locale, key)` identity: an existing row is updated (and reactivated) in place, otherwise a new row is inserted. Body: `key` (required), `value` (required; max 65,535 bytes, may contain {param} placeholders), `domain` (default: messages), `locale` (default: en). Requires the `i18n.manage` permission.
     */
    post: operations['i18nTranslationsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/i18n/translations/{uuid}': {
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
     * Update Translation Value
     * @description Updates the value of one persisted translation by UUID. Body: `value` (required; new translated message, max 65,535 bytes). Requires the `i18n.manage` permission.
     */
    patch: operations['i18nTranslationsUpdate']
    trace?: never
  }
  '/import-export/adapters': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Import/Export Adapters
     * @description Lists the importer and exporter adapters registered through the `import_export.importer` and `import_export.exporter` service tags, with their keys and labels. Requires the `import_export.view` permission.
     */
    get: operations['importExportAdaptersIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/exports': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Queue Export Job
     * @description Creates an export job for a registered exporter adapter, plans deterministic batches, and queues one batch job per batch. Exports always run in commit mode. Body: `adapter` (required; exporter adapter key, see GET /import-export/adapters), `format` (requested output format, default: ndjson; interpreted by the adapter's plan), `batch_size` (requested records per batch, default: 500; the adapter's plan decides), `filters` (adapter-specific record filters, available to the adapter during plan()), `options` (adapter-specific options, available to the adapter during plan()). Requires the `import_export.run_export` permission.
     */
    post: operations['importExportExportsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/imports': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Queue Import Job
     * @description Creates an import job for a registered importer adapter, plans deterministic batches, and queues one batch job per batch. Defaults to `dry_run` mode; pass `mode=commit` to write. Body: `adapter` (required; importer adapter key, see GET /import-export/adapters), `path` (required; relative source file path under the configured source disk root), `disk` (source storage disk, default: uploads), `mime_type` (optional source MIME type hint), `metadata` (optional source metadata passed to the adapter's supports()/plan(); size_bytes is ignored), `mode` (import mode: dry_run|commit, default: dry_run), `batch_size` (requested records per batch, default: 500; the adapter's plan decides), `options` (adapter-specific options, available to the adapter during plan()). Requires the `import_export.run_import` permission.
     */
    post: operations['importExportImportsStore']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Import/Export Jobs
     * @description Lists the caller's import/export jobs, newest first, optionally filtered by type and status. Users with `import_export.manage_all` can see all jobs. Requires the `import_export.view` permission.
     */
    get: operations['importExportJobsIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Show Import/Export Job
     * @description Retrieves one caller-owned job with its progress counters, links, and all of its batches. Users with `import_export.manage_all` can retrieve any job. Requires the `import_export.view` permission.
     */
    get: operations['importExportJobsShow']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/cancel': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Cancel Import/Export Job
     * @description Cancels a caller-owned pending, planning, queued, or running job and dispatches ImportExportJobCancelled. Batches that have not been claimed yet observe the cancellation and exit; an in-flight batch finishes its current run. Users with `import_export.manage_all` can cancel any job. Requires the `import_export.cancel` permission.
     */
    post: operations['importExportJobsCancel']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/errors': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Import/Export Job Errors
     * @description Retrieves the stored row errors for one caller-owned job. Errors are capped per severity; once the cap is reached, further errors only increment the job's `error_overflow_count`. Users with `import_export.manage_all` can retrieve errors for any job. Requires the `import_export.view` permission.
     */
    get: operations['importExportJobsErrors']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/failed-records/export': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Export Failed Records
     * @description Writes the stored failed-record errors for a caller-owned job to a managed private ndjson or csv file. Users with `import_export.manage_all` can export failures for any job. Body: `format` (output format: ndjson|csv, default: ndjson). Requires the `import_export.export_failed_records` permission.
     */
    post: operations['importExportJobsFailedRecordsExport']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/report': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Show Import/Export Job Report
     * @description Returns the latest stored report for a caller-owned job, or builds one on demand from the current job state (type, adapter, status, totals, failed and overflow counts). Users with `import_export.manage_all` can retrieve reports for any job. Requires the `import_export.view` permission.
     */
    get: operations['importExportJobsReport']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/import-export/jobs/{uuid}/retry': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Retry Import/Export Job
     * @description Re-queues the failed batches of a caller-owned job whose adapter implements RetryableAdapterInterface and reports retryable() === true. Each failed batch is reset to pending and re-delivered in full, so retryable adapters must apply records idempotently (upsert by a stable source key). Users with `import_export.manage_all` can retry any job. Requires the `import_export.retry` permission.
     */
    post: operations['importExportJobsRetry']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/payvia/payments/confirm': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Confirm Payment via Gateway
     * @description Verifies a payment with a configured gateway (Paystack, Stripe, etc.) and upserts a record into the generic `payments` table. Body: `reference` (required; provider transaction reference), `gateway` (gateway key from `payvia.gateways` config, defaults to `payvia.default_gateway`), `payable_type` (optional logical type for the payable, e.g. subscription, order), `payable_id` (optional identifier of the payable in its domain), `metadata` (optional free-form JSON metadata to persist), `options` (optional gateway-specific options passed to the gateway driver). Requires authentication. The stored `user_uuid` is always derived from the authenticated session and is NOT caller-settable; supplying a `user_uuid` that differs from the session returns 422. When the reference has a payment intent of its own, the supplied `payable_type`/`payable_id` must be the pair that intent is bound to; attributing the reference to any other payable returns 409 and confirms nothing.
     */
    post: operations['postPayviaPaymentsConfirm']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/payvia/webhooks/{gateway}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Receive Gateway Webhook
     * @description Receives provider webhooks for the given gateway. This endpoint is unauthenticated; signature verification is performed inside Payvia using the raw request body and provider headers. The request body is the provider-specific webhook payload (e.g. a Stripe or Paystack event envelope) and is passed through verbatim.
     */
    post: operations['postPayviaWebhooksByGateway']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/robots.txt': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** robots.txt */
    get: operations['getRobotstxt']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/shop': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /shop */
    get: operations['getShop']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/shop/categories/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /shop/categories/{slug} */
    get: operations['getShopCategoriesBySlug']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/shop/products/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /shop/products/{slug} */
    get: operations['getShopProductsBySlug']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/shop/wishlist': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /shop/wishlist */
    get: operations['getShopWishlist']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/sitemap.xml': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** sitemap.xml (adaptive urlset/index) */
    get: operations['getSitemapxml']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/sitemap/{n}.xml': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** sitemap page file */
    get: operations['getSitemapNxml']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/2fa/disable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Disable Two-Factor Authentication
     * @description Disables 2FA for the authenticated user. Requires a recent 2FA verification on the current session (within the configured freshness window); otherwise re-elevation is required.
     */
    post: operations['2faDisable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/2fa/enable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Enable Two-Factor Authentication
     * @description Begins 2FA enrollment for the authenticated user: emails a 6-digit PIN and returns a short-lived challenge_token. Submit both to POST /2fa/verify to complete enrollment.
     */
    post: operations['2faEnable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/2fa/verify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Verify Two-Factor Code
     * @description Verifies the emailed PIN against a challenge_token. No auth header is required — the challenge_token authenticates the request. For a login challenge it completes login and returns the full session (identical to POST /auth/login); for an enrollment challenge it returns just {success, message}. Body: `challenge_token` (required), `code` (required, 6-digit PIN), `auth_transport` (optional: "cookie" completes a login with the browser-session cookies instead of tokens in the body, as on POST /auth/login).
     */
    post: operations['2faVerify']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/forgot-password': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Forgot Password
     * @description Initiates the password reset process by sending a reset code. Body: `email` (required).
     */
    post: operations['postV1AuthForgotpassword']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/login': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * User Login
     * @description Authenticates a user with username/email and password
     */
    post: operations['postV1AuthLogin']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/logout': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * User Logout
     * @description Invalidates the current authentication token
     */
    post: operations['postV1AuthLogout']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/refresh-permissions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Refresh User Permissions
     * @description Updates the session with fresh user permissions and returns a new token
     */
    post: operations['postV1AuthRefreshpermissions']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/refresh-token': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Refresh Token
     * @description Generates new access token using a valid refresh token
     */
    post: operations['postV1AuthRefreshtoken']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/resend-otp': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Resend OTP
     * @description Resends the one-time password (OTP) to the user's email. Body: `email` (required).
     */
    post: operations['postV1AuthResendotp']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/reset-password': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Reset Password
     * @description Resets the user's password using the single-use reset_token returned by POST /auth/verify-otp with purpose=password_reset. Body: `reset_token` (required), `password` (required).
     */
    post: operations['postV1AuthResetpassword']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/session/logout': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * End the browser session
     * @description Revokes the server-side session and expires both session cookies. Cookie-only; bearer clients use POST /auth/logout. Same-origin requests only.
     */
    post: operations['postV1AuthSessionLogout']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/session/refresh': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Refresh the browser session
     * @description Rotates the session cookie pair using the path-scoped refresh cookie. Returns no tokens. Same-origin requests only.
     */
    post: operations['postV1AuthSessionRefresh']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/validate-token': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Validate Token
     * @description Validates the current authentication token
     */
    post: operations['postV1AuthValidatetoken']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/verify-email': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Verify Email
     * @description Sends a verification code to the provided email. Body: `email` (required).
     */
    post: operations['postV1AuthVerifyemail']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/auth/verify-otp': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Verify OTP
     * @description Verifies the one-time password (OTP) sent to a user's email. When purpose=password_reset, returns a short-lived reset_token to submit to POST /auth/reset-password. Body: `email` (required), `otp` (required), `purpose` (optional; use password_reset for the reset flow).
     */
    post: operations['postV1AuthVerifyotp']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/blobs': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Upload File
     * @description Upload a file via multipart form data or base64 encoding.
     */
    post: operations['postV1Blobs']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/blobs/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Retrieve Blob
     * @description Retrieve blob file content with optional image resizing.
     */
    get: operations['getV1BlobsByUuid']
    put?: never
    post?: never
    /**
     * Delete Blob
     * @description Soft-delete a blob and remove its underlying file from storage
     */
    delete: operations['deleteV1BlobsByUuid']
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/blobs/{uuid}/info': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Blob Metadata
     * @description Retrieve blob metadata without downloading the file content
     */
    get: operations['getV1BlobsByUuidInfo']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/blobs/{uuid}/signed-url': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /**
     * Generate Signed URL
     * @description Generate a temporary signed URL for accessing a private blob.
     */
    post: operations['postV1BlobsByUuidSignedurl']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/collections/{name}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** List rows in a collection */
    get: operations['getV1CollectionsByName']
    put?: never
    /** Create a row */
    post: operations['postV1CollectionsByName']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/collections/{name}/bulk': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** Bulk-create rows (all-or-nothing) */
    post: operations['postV1CollectionsByNameBulk']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/collections/{name}/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** Get a row by UUID */
    get: operations['getV1CollectionsByNameByUuid']
    put?: never
    post?: never
    /** Delete a row */
    delete: operations['deleteV1CollectionsByNameByUuid']
    options?: never
    head?: never
    /** Update a row */
    patch: operations['patchV1CollectionsByNameByUuid']
    trace?: never
  }
  '/v1/content/{type}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List published entries of a content type
     * @description Published entries only. Cursor pagination by default; `page`/`perPage` switches to offset. Filter and sort are accepted only on filterable fields.
     */
    get: operations['getV1ContentByType']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/content/{type}/archive/{field}/{term}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /v1/content/{type}/archive/{field}/{term} */
    get: operations['getV1ContentByTypeArchiveByFieldByTerm']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/content/{type}/facets': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /v1/content/{type}/facets */
    get: operations['getV1ContentByTypeFacets']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/content/{type}/{slugOrUuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get a single published entry by slug or UUID
     * @description Resolved by route slug or 12-char entry UUID; published only (draft/unpublished → 404). Supports `If-None-Match` → 304.
     */
    get: operations['getV1ContentByTypeBySlugoruuid']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/extensions': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /v1/extensions */
    get: operations['getV1Extensions']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/extensions/catalog': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /** GET /v1/extensions/catalog */
    get: operations['getV1ExtensionsCatalog']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/extensions/disable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/extensions/disable */
    post: operations['postV1ExtensionsDisable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/extensions/enable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/extensions/enable */
    post: operations['postV1ExtensionsEnable']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/extensions/install': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/extensions/install */
    post: operations['postV1ExtensionsInstall']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/me': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get Current User
     * @description Returns the authenticated principal's account plus a nested `profile` object. Supports REST dot-path field selection via `?fields=` (e.g. `?fields=id,email`, `?fields=email,profile.first_name`); unknown/disallowed fields are pruned. Exposable columns are config-driven (`config/users.php`, `me` audience); `password`/`deleted_at` are never exposed.
     */
    get: operations['usersMe']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/menus/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Resolved navigation menu
     * @description Published-only tree: entry items resolve to live public paths; items whose target is not published are omitted with their subtree. Labels follow the locale fallback chain (requested → default → any).
     */
    get: operations['getV1MenusBySlug']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/preview/{token}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Read a draft via a signed preview token
     * @description Unauthenticated — the token in the path is the only credential, and this is the only way to read unpublished content. Returns the draft, or the version the token pins.
     */
    get: operations['getV1PreviewByToken']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/seo/meta/{type}/{slug}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Resolved SEO meta for a published entry
     * @description Resolution per field: per-entry override → per-type fallback field → site default. Canonical/hreflang are intentionally absent — they live on the core delivery `seo` object.
     */
    get: operations['getV1SeoMetaByTypeBySlug']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/continue': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/continue */
    post: operations['postV1SignupContinue']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/member': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/member */
    post: operations['postV1SignupMember']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/member/join': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/member/join */
    post: operations['postV1SignupMemberJoin']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/reverify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/reverify */
    post: operations['postV1SignupReverify']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/verify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/verify */
    post: operations['postV1SignupVerify']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/workspace': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/workspace */
    post: operations['postV1SignupWorkspace']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/signup/workspace/authenticated': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    get?: never
    put?: never
    /** POST /v1/signup/workspace/authenticated */
    post: operations['postV1SignupWorkspaceAuthenticated']
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/users': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * List Users
     * @description Paginated list of users + nested public profile (the `users` audience). Off by default; enabled via `USERS_USER_LIST_ENABLED=true`. Requires the `users.view` permission. Supports `?page`/`?per_page` (clamped), per-item `?fields=`, and `?filter[...]`/`?sort`/`?search` over username + profile name (email only when `allow_email_filter`). Soft-deleted profiles never affect membership or order.
     */
    get: operations['usersIndex']
    put?: never
    post?: never
    delete?: never
    options?: never
    head?: never
    patch?: never
    trace?: never
  }
  '/v1/users/{uuid}': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    /**
     * Get User by UUID
     * @description Returns another user's account plus their public `profile`. Off by default — enabled via `USERS_USER_LOOKUP_ENABLED=true` (or `config/users.php`) — and requires the `users.view` permission. Supports REST dot-path field selection via `?fields=`; unknown/disallowed fields are pruned. Exposable columns are config-driven (`config/users.php`, `users` audience), which is intentionally narrower than the `me` audience.
     */
    get: operations['usersShow']
    put?: never
    post?: never
    delete?: never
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
  accountSession: {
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
  postFormsSubmit: {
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
  getPreviewExit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getShopBlocksAddtocart: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getShopBlocksFeaturedproduct: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getShopCart: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postShopCartAdd: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postShopCartDiscount: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postShopCartRemove: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postShopCartUpdate: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postShopCheckoutPlace: {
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
  postShopCheckoutQuote: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getShopWishlistItems: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountAsset: {
    parameters: {
      query?: never
      header?: never
      path: {
        file: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getThalloLayerscss: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getThalloPreviewassetsByTokenByPath: {
    parameters: {
      query?: never
      header?: never
      path: {
        token: string
        path: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getThalloRuntimeByFile: {
    parameters: {
      query?: never
      header?: never
      path: {
        file: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getThalloShopByFile: {
    parameters: {
      query?: never
      header?: never
      path: {
        file: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountDashboard: {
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
  accountForgot: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountForgotSubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountLogin: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountLoginSubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountLoginVerify: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountLoginVerifySubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountLogout: {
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
  accountProfilePassword: {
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
  accountProfile: {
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
  accountProfileName: {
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
  accountRegister: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountRegisterSubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountResend: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountReset: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountResetSubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountVerify: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountVerifyReset: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountVerifyResetSubmit: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  accountVerifySubmit: {
    parameters: {
      query?: never
      header?: never
      path: {
        intentUuid: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getAdminConfig: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Runtime config: apiBase, sitePreviewUrl, defaultLocale, installed, apiDocsPath. */
      200: {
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
  postAdminSetup: {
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
         *       "site_name": "example",
         *       "admin_email": "user@example.com",
         *       "admin_password": "example",
         *       "locale": "example",
         *       "admin_url": "example"
         *     }
         */
        'application/json': {
          site_name: string
          /** Format: email */
          admin_email: string
          admin_password: string
          locale: string
          /** @description Where the admin is: its origin and base path. Sent by the web setup form. */
          admin_url?: string | null
        }
      }
    }
    responses: {
      /** @description Setup complete; the first admin was created. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Already installed — setup is permanently locked. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid setup payload (site name, admin email/password, locale). */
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
  getAuditlogs: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Audit log retrieved */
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
              occurred_at?: string
              actor_uuid?: string | null
              actor_label?: string | null
              action?: string
              category?: string
              target_type?: string | null
              target_uuid?: string | null
              target_label?: string | null
              changes?: unknown[] | null
              context?: unknown[] | null
              created_at?: string | null
            }[]
          }
        }
      }
      /** @description Not authenticated */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing audit.view permission */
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
  getAuditlogsByUuid: {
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
      /** @description Audit log entry retrieved */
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
              occurred_at?: string
              actor_uuid?: string | null
              actor_label?: string | null
              action?: string
              category?: string
              target_type?: string | null
              target_uuid?: string | null
              target_label?: string | null
              changes?: unknown[] | null
              context?: unknown[] | null
              created_at?: string | null
            }
          }
        }
      }
      /** @description Not authenticated */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing audit.view permission */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Audit log entry not found */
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
  getCart: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getCheckout: {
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
  postCheckout: {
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
  getCheckoutCancelByRef: {
    parameters: {
      query?: never
      header?: never
      path: {
        ref: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getCheckoutConfirmationByRef: {
    parameters: {
      query?: never
      header?: never
      path: {
        ref: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getCheckoutPayCancelByLinkuuidBySignature: {
    parameters: {
      query?: never
      header?: never
      path: {
        linkUuid: string
        signature: string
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
  getCheckoutPayReturnByLinkuuidBySignature: {
    parameters: {
      query?: never
      header?: never
      path: {
        linkUuid: string
        signature: string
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
  getCheckoutPayByToken: {
    parameters: {
      query?: never
      header?: never
      path: {
        token: string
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
  postCheckoutPayByTokenInitiate: {
    parameters: {
      query?: never
      header?: never
      path: {
        token: string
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
  getCheckoutReturnByRef: {
    parameters: {
      query?: never
      header?: never
      path: {
        ref: string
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getCommerceAccountAddresses: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Addresses retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  postCommerceAccountAddresses: {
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
         *       "label": "example",
         *       "address": "example",
         *       "is_default_shipping": true,
         *       "is_default_billing": true
         *     }
         */
        'application/json': {
          label?: string | null
          address: unknown[]
          is_default_shipping?: boolean | null
          is_default_billing?: boolean | null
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
      /** @description Address created */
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
  deleteCommerceAccountAddressesByUuid: {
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
      /** @description Address deleted */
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
      /** @description Address not found */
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
  patchCommerceAccountAddressesByUuid: {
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
          address?: unknown[] | null
          is_default_shipping?: boolean | null
          is_default_billing?: boolean | null
        }
      }
    }
    responses: {
      /** @description Address updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Address not found */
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
  getCommerceAccountWishlist: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Wishlist retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  postCommerceAccountWishlist: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          product_uuid?: string
        }
      }
    }
    responses: {
      /** @description Saved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Unavailable product, or the wishlist is full */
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
  postCommerceAccountWishlistImport: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          product_uuids?: string[]
        }
      }
    }
    responses: {
      /** @description Import result */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  deleteCommerceAccountWishlistByProductuuid: {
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
      /** @description Removed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  deleteCommerceAdminAddonsByUuid: {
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
  patchCommerceAdminAddonsByUuid: {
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
  deleteCommerceAdminAttributevaluesByUuid: {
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
  patchCommerceAdminAttributevaluesByUuid: {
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
  getCommerceAdminAttributes: {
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
  postCommerceAdminAttributes: {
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
  getCommerceAdminAttributesByUuid: {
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
  deleteCommerceAdminAttributesByUuid: {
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
  patchCommerceAdminAttributesByUuid: {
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
  postCommerceAdminAttributesByUuidValues: {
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
  getCommerceAdminCategories: {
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
  postCommerceAdminCategories: {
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
  getCommerceAdminCategoriesByUuid: {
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
  deleteCommerceAdminCategoriesByUuid: {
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
  patchCommerceAdminCategoriesByUuid: {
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
  getCommerceAdminCustomers: {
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
  getCommerceAdminCustomersByKey: {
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
  getCommerceAdminDiscounts: {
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
  postCommerceAdminDiscounts: {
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
  getCommerceAdminDiscountsByUuid: {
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
  deleteCommerceAdminDiscountsByUuid: {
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
  patchCommerceAdminDiscountsByUuid: {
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
  deleteCommerceAdminDownloadsByUuid: {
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
  patchCommerceAdminDownloadsByUuid: {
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
  putCommerceAdminGrantsByUuidRefundaccessoverride: {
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
  deleteCommerceAdminGrantsByUuidRefundaccessoverride: {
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
  postCommerceAdminGrantsByUuidRevoke: {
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
  getCommerceAdminLocations: {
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
  postCommerceAdminLocations: {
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
  getCommerceAdminLocationsByUuid: {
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
  patchCommerceAdminLocationsByUuid: {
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
  postCommerceAdminLocationsByUuidArchive: {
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
  postCommerceAdminLocationsByUuidDefault: {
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
  postCommerceAdminLocationsByUuidUnarchive: {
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
  deleteCommerceAdminMediaByUuid: {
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
  patchCommerceAdminMediaByUuid: {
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
  getCommerceAdminOrders: {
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
  getCommerceAdminOrdersDrafts: {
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
  postCommerceAdminOrdersDrafts: {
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
  getCommerceAdminOrdersDraftsByUuid: {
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
  patchCommerceAdminOrdersDraftsByUuid: {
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
  postCommerceAdminOrdersDraftsByUuidCancel: {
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
  postCommerceAdminOrdersDraftsByUuidFinalize: {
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
  postCommerceAdminOrdersDraftsByUuidLines: {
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
  deleteCommerceAdminOrdersDraftsByUuidLinesByLineuuid: {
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
  patchCommerceAdminOrdersDraftsByUuidLinesByLineuuid: {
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
  postCommerceAdminOrdersDraftsByUuidRecalculate: {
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
  getCommerceAdminOrdersByUuid: {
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
  deleteCommerceAdminOrdersByUuidArtifact: {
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
  postCommerceAdminOrdersByUuidCancel: {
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
  postCommerceAdminOrdersByUuidFulfill: {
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
  getCommerceAdminOrdersByUuidInvoicedata: {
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
  postCommerceAdminOrdersByUuidMarkpaid: {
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
  getCommerceAdminOrdersByUuidNotes: {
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
  postCommerceAdminOrdersByUuidNotes: {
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
  getCommerceAdminOrdersByUuidPaymentlink: {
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
  postCommerceAdminOrdersByUuidPaymentlink: {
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
  deleteCommerceAdminOrdersByUuidPaymentlink: {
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
  getCommerceAdminOrdersByUuidRefunds: {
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
  postCommerceAdminOrdersByUuidRefunds: {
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
  getCommerceAdminProducts: {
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
  postCommerceAdminProducts: {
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
  postCommerceAdminProductsBulkstatus: {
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
  getCommerceAdminProductsByUuid: {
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
  deleteCommerceAdminProductsByUuid: {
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
  patchCommerceAdminProductsByUuid: {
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
  getCommerceAdminProductsByUuidAddons: {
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
  postCommerceAdminProductsByUuidAddons: {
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
  getCommerceAdminProductsByUuidAttributes: {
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
  putCommerceAdminProductsByUuidAttributes: {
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
  getCommerceAdminProductsByUuidCategories: {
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
  putCommerceAdminProductsByUuidCategories: {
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
  getCommerceAdminProductsByUuidChildren: {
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
  putCommerceAdminProductsByUuidChildren: {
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
  getCommerceAdminProductsByUuidMedia: {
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
  postCommerceAdminProductsByUuidMedia: {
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
  putCommerceAdminProductsByUuidMediaOrder: {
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
  getCommerceAdminProductsByUuidOrders: {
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
  getCommerceAdminProductsByUuidStock: {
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
  getCommerceAdminProductsByUuidTags: {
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
  putCommerceAdminProductsByUuidTags: {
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
  postCommerceAdminProductsByUuidVariants: {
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
  getCommerceAdminRefunds: {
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
  getCommerceAdminRefundsByUuid: {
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
  getCommerceAdminReportsCustomers: {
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
  getCommerceAdminReportsProducts: {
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
  getCommerceAdminReportsSales: {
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
  getCommerceAdminReportsStock: {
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
  getCommerceAdminReviews: {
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
  postCommerceAdminReviews: {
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
  postCommerceAdminReviewsBulk: {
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
  getCommerceAdminReviewsByUuid: {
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
  deleteCommerceAdminReviewsByUuid: {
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
  postCommerceAdminReviewsByUuidApprove: {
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
  postCommerceAdminReviewsByUuidSpam: {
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
  getCommerceAdminShippingClasses: {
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
  postCommerceAdminShippingClasses: {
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
  getCommerceAdminShippingClassesByUuid: {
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
  deleteCommerceAdminShippingClassesByUuid: {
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
  patchCommerceAdminShippingClassesByUuid: {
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
  getCommerceAdminShippingMethodsByUuid: {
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
  deleteCommerceAdminShippingMethodsByUuid: {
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
  patchCommerceAdminShippingMethodsByUuid: {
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
  getCommerceAdminShippingZones: {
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
  postCommerceAdminShippingZones: {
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
  getCommerceAdminShippingZonesByUuid: {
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
  deleteCommerceAdminShippingZonesByUuid: {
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
  patchCommerceAdminShippingZonesByUuid: {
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
  putCommerceAdminShippingZonesByUuidLocations: {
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
  getCommerceAdminShippingZonesByUuidMethods: {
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
  postCommerceAdminShippingZonesByUuidMethods: {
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
  getCommerceAdminStockMovements: {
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
  getCommerceAdminStockWriteoffs: {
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
  postCommerceAdminStockTransfers: {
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
  getCommerceAdminStockTransfersByUuid: {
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
  postCommerceAdminStockByVariantuuidAdjust: {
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
  getCommerceAdminTags: {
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
  postCommerceAdminTags: {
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
  getCommerceAdminTagsByUuid: {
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
  deleteCommerceAdminTagsByUuid: {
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
  patchCommerceAdminTagsByUuid: {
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
  getCommerceAdminTaxRates: {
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
  postCommerceAdminTaxRates: {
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
  getCommerceAdminTaxRatesByUuid: {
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
  deleteCommerceAdminTaxRatesByUuid: {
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
  patchCommerceAdminTaxRatesByUuid: {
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
  postCommerceAdminVariantsBulkprice: {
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
  getCommerceAdminVariantsLookup: {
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
  patchCommerceAdminVariantsByUuid: {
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
  getCommerceAdminVariantsByUuidDownloads: {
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
  postCommerceAdminVariantsByUuidDownloads: {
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
  getCommerceCart: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Cart retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Cart not found */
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
  postCommerceCart: {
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
      /** @description Cart created */
      201: {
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
  postCommerceCartDiscount: {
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
         *       "code": "example"
         *     }
         */
        'application/json': {
          code: string
        }
      }
    }
    responses: {
      /** @description Discount applied */
      200: {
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
  deleteCommerceCartDiscount: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Discount removed */
      200: {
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
  postCommerceCartLines: {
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
         *       "variant_uuid": "example",
         *       "quantity": 50
         *     }
         */
        'application/json': {
          variant_uuid: string
          quantity: number
          addons?: unknown[] | null
        }
      }
    }
    responses: {
      /** @description Cart updated */
      200: {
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
  deleteCommerceCartLinesByUuid: {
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
      /** @description Cart updated */
      200: {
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
  patchCommerceCartLinesByUuid: {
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
         *       "quantity": 50
         *     }
         */
        'application/json': {
          quantity: number
        }
      }
    }
    responses: {
      /** @description Cart updated */
      200: {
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
  commerceCategoriesIndex: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  postCommerceCheckout: {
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
         *       "buyer": "example",
         *       "addresses": "example",
         *       "shipping_method": "example",
         *       "shipping_address_uuid": "example",
         *       "billing_address_uuid": "example"
         *     }
         */
        'application/json': {
          buyer: unknown[]
          addresses: unknown[]
          shipping_method?: string | null
          shipping_address_uuid?: string | null
          billing_address_uuid?: string | null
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
      /** @description Order placed */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Insufficient stock */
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
  postCommerceCheckoutQuote: {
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
         *       "shipping_address": "example",
         *       "shipping_method": "example"
         *     }
         */
        'application/json': {
          shipping_address?: unknown[]
          shipping_method?: string | null
        }
      }
    }
    responses: {
      /** @description Checkout quoted */
      200: {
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
  getCommerceDownloadsByToken: {
    parameters: {
      query?: never
      header?: never
      path: {
        token: string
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
      /** @description Redirects to a freshly minted signed blob URL */
      302: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown or invalid token */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Download link exhausted, expired, revoked, or refund-blocked */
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
  getCommerceOrders: {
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
      /** @description User not found */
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
  getCommerceOrdersByNumber: {
    parameters: {
      query?: never
      header?: never
      path: {
        number: string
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
  getCommerceOrdersByNumberDownloads: {
    parameters: {
      query?: never
      header?: never
      path: {
        number: string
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
  postCommerceOrdersByNumberDownloadsByGrantuuidUrl: {
    parameters: {
      query?: never
      header?: never
      path: {
        number: string
        grantUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Download URL generated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Order or grant not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Download link exhausted, expired, revoked, or refund-blocked */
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
  postCommerceOrdersByNumberPayment: {
    parameters: {
      query?: never
      header?: never
      path: {
        number: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Payment retry created */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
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
  commerceProductsIndex: {
    parameters: {
      query?: {
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
        /** @description Filter by exact category slug. */
        category?: string
        /** @description Filter by exact tag slug. */
        tag?: string
        /** @description Comma-separated attribute-slug:value-slug pairs, AND semantics, max 5. */
        attributes?: string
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
  commerceProductsShow: {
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
      /** @description Product retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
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
  commerceProductsReviewsIndex: {
    parameters: {
      query?: {
        /** @description Page number. */
        page?: number
        /** @description Items per page, clamped to 100. */
        per_page?: number
      }
      header?: never
      path: {
        slug: string
      }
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
  commerceProductsReviewsStore: {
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
         *       "rating": 50,
         *       "body": "example",
         *       "author_name": "example",
         *       "author_email": "user@example.com"
         *     }
         */
        'application/json': {
          rating: number
          body: string
          author_name: string
          /** Format: email */
          author_email: string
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
      /** @description Review submitted */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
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
  getEmailSettings: {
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
  putEmailSettings: {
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
  postEmailSettingsTest: {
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
  getEmailTemplates: {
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
  putEmailTemplatesByKey: {
    parameters: {
      query?: never
      header?: never
      path: {
        key: string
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
  deleteEmailTemplatesByKey: {
    parameters: {
      query?: never
      header?: never
      path: {
        key: string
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
  postEmailTemplatesByKeyTest: {
    parameters: {
      query?: never
      header?: never
      path: {
        key: string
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
  i18nExport: {
    parameters: {
      query?: {
        /** @description Filter by locale code */
        locale?: string
        /** @description Filter by translation domain */
        domain?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Catalog exported */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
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
  i18nImport: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Catalog imported (returns imported row count) */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing or malformed catalog payload) */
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
  i18nLocalesIndex: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Locales retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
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
  i18nLocalesStore: {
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
      /** @description Locale created */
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
      /** @description Forbidden */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing/malformed fields, duplicate code, or fallback cycle) */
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
  i18nLocalesUpdate: {
    parameters: {
      query?: never
      header?: never
      path: {
        code: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Locale updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Locale not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (empty payload, code change, malformed fields, fallback cycle, or clearing/disabling the only default) */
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
  i18nMissingIndex: {
    parameters: {
      query?: {
        /** @description Filter by locale code */
        locale?: string
        /** @description Filter by translation domain */
        domain?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Missing translations retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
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
  i18nTranslationsIndex: {
    parameters: {
      query?: {
        /** @description Filter by locale code */
        locale?: string
        /** @description Filter by translation domain */
        domain?: string
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Translations retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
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
  i18nTranslationsStore: {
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
      /** @description Translation saved */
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
      /** @description Forbidden */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing/oversized key/value or malformed locale) */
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
  i18nTranslationsUpdate: {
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
      /** @description Translation updated */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Translation not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing or oversized value) */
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
  importExportAdaptersIndex: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Adapters retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.view) */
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
  importExportExportsStore: {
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
      /** @description Export job queued */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown adapter */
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
      /** @description Permission denied (import_export.run_export) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing adapter) */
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
  importExportImportsStore: {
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
      /** @description Import job queued */
      201: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown adapter or source not supported by the adapter */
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
      /** @description Permission denied (import_export.run_import) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (missing adapter or path) */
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
  importExportJobsIndex: {
    parameters: {
      query?: {
        /** @description Filter by job type */
        type?: 'import' | 'export'
        /** @description Filter by status */
        status?:
          | 'pending'
          | 'planning'
          | 'queued'
          | 'running'
          | 'completed'
          | 'failed'
          | 'cancelled'
        /** @description Maximum jobs to return, 1-200 (default: 50) */
        limit?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Jobs retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.view) */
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
  importExportJobsShow: {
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
      /** @description Job retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.view) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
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
  importExportJobsCancel: {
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
      /** @description Job cancelled */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.cancel) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid status transition (job already completed, failed, or cancelled) */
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
  importExportJobsErrors: {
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
      /** @description Errors retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.view) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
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
  importExportJobsFailedRecordsExport: {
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
      /** @description Failed records exported */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.export_failed_records) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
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
  importExportJobsReport: {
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
      /** @description Report retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.view) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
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
  importExportJobsRetry: {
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
      /** @description Retry queued */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Permission denied (import_export.retry) */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Job not found */
      404: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Adapter is not retryable */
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
  postPayviaPaymentsConfirm: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Payment verified and recorded */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The reference is bound to a different payable than the one supplied (`payable_mismatch`); nothing is recorded, dispatched, or settled */
      409: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Validation failed (also returned if a user_uuid that differs from the authenticated session is supplied) */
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
  postPayviaWebhooksByGateway: {
    parameters: {
      query?: never
      header?: never
      path: {
        gateway: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Webhook accepted */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid signature */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Gateway not found or unsupported */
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
  getRobotstxt: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description robots.txt content. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'text/plain': string
        }
      }
      /** @description No public_url_base configured. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'text/plain': string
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
  getShop: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getShopCategoriesBySlug: {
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
      /** @description Successful response */
      200: {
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
  getShopProductsBySlug: {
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
      /** @description Successful response */
      200: {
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
  getShopWishlist: {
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
      /** @description Unexpected server error. */
      500: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
    }
  }
  getSitemapxml: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Sitemap XML. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/xml': string
        }
      }
      /** @description No public_url_base configured. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'text/plain': string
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
  getSitemapNxml: {
    parameters: {
      query?: never
      header?: never
      path: {
        n: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Sitemap page XML. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/xml': string
        }
      }
      /** @description Page number out of range. */
      404: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'text/plain': string
        }
      }
      /** @description No public_url_base configured. */
      409: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'text/plain': string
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
  '2faDisable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Two-factor authentication disabled */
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
      /** @description Recent two-factor verification is required to perform this action */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Too many requests */
      429: {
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
  '2faEnable': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Two-factor code sent */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              challenge_token?: string
              expires_in?: number
              delivered_to?: string
            }
          }
        }
      }
      /** @description Authentication required */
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
      /** @description Too many requests */
      429: {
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
  '2faVerify': {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Verification successful */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid or expired verification */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Too many requests */
      429: {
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
  postV1AuthForgotpassword: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          email?: string
        }
      }
    }
    responses: {
      /** @description Password reset instructions sent to email */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              email?: string
              expires_in?: number
            }
          }
        }
      }
      /** @description Invalid email format */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Email not found */
      404: {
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
  postV1AuthLogin: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          username?: string
          password?: string
          provider?: string | null
          remember?: boolean | null
          auth_transport?: string | null
        }
      }
    }
    responses: {
      /** @description Login successful */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              access_token?: string
              token_type?: string
              expires_in?: number
              refresh_token?: string
              user?: unknown[]
              two_factor_required?: boolean | null
              challenge_token?: string | null
              delivered_to?: string | null
            }
          }
        }
      }
      /** @description Missing required fields */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid credentials */
      401: {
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
  postV1AuthLogout: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Logout successful */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthorized - not logged in */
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
  postV1AuthRefreshpermissions: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Permissions refreshed successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              access_token?: string
              refresh_token?: string
              permissions?: unknown[]
              updated_at?: string
            }
          }
        }
      }
      /** @description Missing or invalid token */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unauthorized - invalid token */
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
  postV1AuthRefreshtoken: {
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
         *       "refresh_token": "example"
         *     }
         */
        'application/json': {
          refresh_token: string
        }
      }
    }
    responses: {
      /** @description Successful response */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              access_token?: string
              refresh_token?: string
              expires_in?: number
              token_type?: string
              user?: unknown[]
            }
          }
        }
      }
      /** @description Missing refresh token */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid refresh token */
      401: {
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
  postV1AuthResendotp: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          email?: string
        }
      }
    }
    responses: {
      /** @description OTP resent successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              email?: string
              expires_in?: number
            }
          }
        }
      }
      /** @description Invalid email address */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Email not found */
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
  postV1AuthResetpassword: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          reset_token?: string
          password?: string
        }
      }
    }
    responses: {
      /** @description Password has been reset successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid password format */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Email not found */
      404: {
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
  postV1AuthSessionLogout: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Logged out */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Request is not same-origin */
      403: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Cookies cleared but server-side revocation failed */
      500: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
    }
  }
  postV1AuthSessionRefresh: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Session refreshed */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Missing or expired refresh cookie */
      401: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Request is not same-origin */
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
  postV1AuthValidatetoken: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Token is valid */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              user?: unknown[]
              is_valid?: boolean
            }
          }
        }
      }
      /** @description Invalid or expired token */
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
  postV1AuthVerifyemail: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          email?: string
        }
      }
    }
    responses: {
      /** @description Verification code has been sent to your email */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              email?: string
              expires_in?: number
            }
          }
        }
      }
      /** @description Invalid email address */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Email not found */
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
  postV1AuthVerifyotp: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'application/json': {
          email?: string
          otp?: string
          purpose?: string | null
        }
      }
    }
    responses: {
      /** @description OTP verified successfully */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Invalid OTP */
      400: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description OTP expired */
      401: {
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
  postV1Blobs: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody: {
      content: {
        'multipart/form-data': {
          /** Format: binary */
          file: string
          path_prefix?: string
          /** @enum {string} */
          visibility?: 'public' | 'private'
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
      /** @description Upload successful */
      201: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              type?: string
              url?: string
              thumb_url?: string | null
              mime_type?: string
              size_bytes?: number
              width?: number | null
              height?: number | null
              duration_s?: number | null
              filename?: string
              path?: string
              blob_uuid?: string
              visibility?: string
            }
          }
        }
      }
      /** @description Missing file upload or invalid base64 data */
      400: {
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
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description File too large */
      413: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unsupported file type */
      415: {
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
  getV1BlobsByUuid: {
    parameters: {
      query?: {
        /** @description Resize target width in pixels (images only) */
        width?: number
        /** @description Resize target height in pixels (images only) */
        height?: number
        /** @description Output quality 1-100 (images only) */
        quality?: number
        /** @description Output format for conversion (images only) */
        format?: string
        /** @description Resize fit mode (images only) */
        fit?: string
      }
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description File content with appropriate Content-Type header */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/octet-stream': string
        }
      }
      /** @description Authentication required for private blob */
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
      /** @description Blob not found */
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
  deleteV1BlobsByUuid: {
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
      /** @description Blob deleted */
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
            }
          }
        }
      }
      /** @description Authentication required */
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
      /** @description Blob not found */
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
  getV1BlobsByUuidInfo: {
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
      /** @description Blob metadata retrieved */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: Record<string, never>
          }
        }
      }
      /** @description Authentication required */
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
      /** @description Blob not found */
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
  postV1BlobsByUuidSignedurl: {
    parameters: {
      query?: {
        /** @description URL lifetime in seconds (default: 3600, max: 604800) */
        ttl?: number
      }
      header?: never
      path: {
        uuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Signed URL generated */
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
              signed_url?: string
              expires_in?: number
              expires_at?: string
              native_url?: string
            }
          }
        }
      }
      /** @description Signed URLs are disabled */
      400: {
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
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Blob not found */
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
  getV1CollectionsByName: {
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
  postV1CollectionsByName: {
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
  postV1CollectionsByNameBulk: {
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
      /** @description Rows created. */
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
  getV1CollectionsByNameByUuid: {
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
  deleteV1CollectionsByNameByUuid: {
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
  patchV1CollectionsByNameByUuid: {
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
  getV1ContentByType: {
    parameters: {
      query?: {
        /** @description Content locale to read. Single-entry reads walk the configured i18n fallback chain; when omitted, this defaults to the i18n default locale. */
        locale?: string
        /** @description Sort by a filterable field, `sort=field:asc` or `sort=field:desc`. Defaults to `published_at:desc`. */
        sort?: string
        /** @description Opaque keyset cursor taken from a previous response's `next_cursor`. Cursor (default) mode only. */
        cursor?: string
        /** @description Page number. Supplying `page` or `perPage` switches the response to the offset-pagination envelope. */
        page?: number
        /** @description Items per page for offset pagination (clamped to delivery.max_per_page). */
        perPage?: number
        /** @description Typed filters on filterable fields using bracket syntax `filter[field][op]=value`. Operators: eq, neq, gt, gte, lt, lte, in. Only fields declared filterable are accepted. */
        filter?: string[]
      }
      header?: never
      path: {
        type: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description A page of published entries (cursor mode by default; offset mode replaces `data` with the item array plus top-level pagination keys). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              items?: {
                uuid?: string | null
                locale?: string | null
                version?: number | null
                /** Format: date-time */
                published_at?: string | null
                fields?: Record<string, never>
              }[]
              next_cursor?: string | null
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
      /** @description Filter or sort references a non-filterable field or an unsupported operator. */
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
  getV1ContentByTypeArchiveByFieldByTerm: {
    parameters: {
      query?: {
        /** @description Content locale to read. Single-entry reads walk the configured i18n fallback chain; when omitted, this defaults to the i18n default locale. */
        locale?: string
        /** @description Sort by a filterable field, `sort=field:asc` or `sort=field:desc`. Defaults to `published_at:desc`. */
        sort?: string
        /** @description Opaque keyset cursor taken from a previous response's `next_cursor`. Cursor (default) mode only. */
        cursor?: string
        /** @description Page number. Supplying `page` or `perPage` switches the response to the offset-pagination envelope. */
        page?: number
        /** @description Items per page for offset pagination (clamped to delivery.max_per_page). */
        perPage?: number
        /** @description Typed filters on filterable fields using bracket syntax `filter[field][op]=value`. Operators: eq, neq, gt, gte, lt, lte, in. Only fields declared filterable are accepted. */
        filter?: string[]
      }
      header?: never
      path: {
        type: string
        field: string
        term: string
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
  getV1ContentByTypeFacets: {
    parameters: {
      query: {
        /** @description Comma-separated filterable reference field names to count, e.g. `fields=categories,tags`. */
        fields: string
        /** @description Content locale; defaults to the i18n default locale. */
        locale?: string
        /** @description Max terms per field (default 100, capped at 500). */
        limit?: number
      }
      header?: never
      path: {
        type: string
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
  getV1ContentByTypeBySlugoruuid: {
    parameters: {
      query?: {
        /** @description Content locale to read (defaults to the i18n default locale). */
        locale?: string
      }
      header?: never
      path: {
        type: string
        slugOrUuid: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The published entry with SEO metadata. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              uuid?: string | null
              locale?: string | null
              version?: number | null
              /** Format: date-time */
              published_at?: string | null
              fields?: Record<string, never>
              seo?: Record<string, never>
            }
          }
        }
      }
      /** @description Not Modified — the supplied If-None-Match ETag still matches the published version. */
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
      /** @description Unknown content type, or no published entry for the given slug/UUID. */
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
  getV1Extensions: {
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
  getV1ExtensionsCatalog: {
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
  postV1ExtensionsDisable: {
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
         *       "package": "example"
         *     }
         */
        'application/json': {
          package: string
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
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  postV1ExtensionsEnable: {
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
         *       "package": "example"
         *     }
         */
        'application/json': {
          package: string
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
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  postV1ExtensionsInstall: {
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
         *       "package": "example"
         *     }
         */
        'application/json': {
          package: string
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
      /** @description Unauthenticated. */
      401: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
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
  usersMe: {
    parameters: {
      query?: never
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Current user account and profile */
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
      /** @description Forbidden. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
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
  getV1MenusBySlug: {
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
      /** @description The resolved menu tree. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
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
  getV1PreviewByToken: {
    parameters: {
      query?: never
      header?: never
      path: {
        token: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description The previewed draft (or pinned version). */
      200: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success: boolean
            message: string
            data: {
              preview?: {
                entry_uuid?: string
                locale?: string
                version_uuid?: string | null
                version?: number | null
                schema_version?: number
                fields?: Record<string, never>
              }
            }
          }
        }
      }
      /** @description Invalid or malformed preview token. */
      403: {
        headers: {
          [name: string]: unknown
        }
        content: {
          'application/json': {
            success?: boolean
            message?: string
            error?: {
              code?: number
              timestamp?: string
              request_id?: string
            }
          }
        }
      }
      /** @description The token's target entry/version no longer exists. */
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
  getV1SeoMetaByTypeBySlug: {
    parameters: {
      query?: never
      header?: never
      path: {
        type: string
        slug: string
      }
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Resolved meta descriptor for the entry+locale. */
      200: {
        headers: {
          [name: string]: unknown
        }
        content?: never
      }
      /** @description Unknown content type, or no published entry for the route. */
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
  postV1SignupContinue: {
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
  postV1SignupMember: {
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
  postV1SignupMemberJoin: {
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
  postV1SignupReverify: {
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
  postV1SignupVerify: {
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
  postV1SignupWorkspace: {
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
  postV1SignupWorkspaceAuthenticated: {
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
  usersIndex: {
    parameters: {
      query?: {
        /** @description Page number for pagination (default: 1) */
        page?: number
        /** @description Items per page (clamped to configured max) */
        per_page?: number
      }
      header?: never
      path?: never
      cookie?: never
    }
    requestBody?: never
    responses: {
      /** @description Paginated users */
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
      /** @description Missing the users.view permission */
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
  usersShow: {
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
      /** @description User account and public profile */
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
      /** @description Missing the users.view permission */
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
}
