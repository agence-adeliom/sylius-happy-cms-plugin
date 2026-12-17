# Upgrade

## 2.3.7

### easy-media-manager 0.3 accepted

The optional peer dependency on `@agence-adeliom/easy-media-manager` is now `^0.2.0 || ^0.3.0`. With `^0.2.0` alone,
Symfony Flex rewrote the `^0.3.0` of a project back to `^0.2.0` on every `composer update`, which reinstalled 0.2 and
lost the live light/dark switch of the manager (`setTheme()`, 0.3+). Nothing to do: keep `^0.3.0` in `package.json`.

## 2.3.5

### New option: easy-media-manager for the media manager and the media field (opt-in)

The media manager page and the media field (`MediaType`) can be rendered by
[easy-media-manager](https://github.com/agence-adeliom/easy-media-manager) instead of the bundled Vue application.
Nothing changes for a project that does not enable it: the templates render what they rendered in 2.3.4.

To opt in, install the library, enable the two Stimulus controllers and the option (see
[docs/medias.md](docs/medias.md#easy-media-manager-opt-in)):

```bash
npm install @agence-adeliom/easy-media-manager@^0.2.0 react react-dom
```

```json
"@agence-adeliom/sylius-happy-cms-plugin": {
    "media-manager": { "enabled": true, "fetch": "lazy" },
    "media-field": { "enabled": true, "fetch": "lazy" }
}
```

```yaml
sylius_happy_cms:
    media:
        easy_media_manager:
            enabled: true
            theme:                       # optional, "config.theme" of the library
                accent: 'var(--tblr-primary)'
```

Without a `mode` in `theme`, the manager follows the light/dark theme of the admin, live with easy-media-manager 0.3+
(`EasyMedia.setTheme()`), at page load with 0.2.

With the option on:

- `media/manager_view.html.twig` renders the hook `sylius_admin.happy_cms.easy_media` (mount point
  `media/easy_media/manager.html.twig`) instead of `sylius_admin.happy_cms.medias`, without the `media-form` assets.
- The form theme `media/field/media/form.html.twig` renders the block `happy_cms_easy_media_widget`. The options
  `hideExt` and `hidePath` of `MediaType` have no equivalent in the library and are ignored.
- Every admin page gets the configuration of the library (`media/easy_media/config.html.twig`, hook
  `sylius_admin.base#javascripts`).
- `media-form.js` and `media-form.css` of `AssetHappyCMSPackage` point to empty files: the fields and blocks that
  declare them through `MediaType::configureAdminAssets()` no longer load the Vue application. `AssetHappyCMSPackage`
  takes an optional `$easyMediaManager` constructor argument (false by default) for this.
- A choice in a media field dispatches `easy-media-field:change` (detail `file`, `input`). The JavaScript events of
  the Vue application (`file_selected`…) are no longer dispatched.

A project that overrides `media/manager_view.html.twig` or `media/field/media/form.html.twig` to plug its own media
manager can remove these overrides once it enables the option.

In 2.4, the option becomes `true` by default and the Vue application is removed.

### Page builder preview on a front host different from the admin host

The page builder now works when the admin is served from its own host (for example `admin.example.com` for the
admin and `www.example.com` for the shop). The preview no longer needs the admin session on the front:

- the iframe loads a signed URL, valid for a short time (`happy_cms_signed_preview_url()`). The signature is bound to
  the content, its resource, its locale and the admin origin. `SignedPreviewVoter` grants `page_builder` to such a
  request, without any session;
- the page builder talks to the preview with `postMessage` only. A script, `page-builder-preview.js`, is injected
  before `</body>` of the signed preview responses (`PreviewResponseListener`), like the Symfony debug toolbar;
- before each reload of the preview, the page builder asks a new signed URL to
  `sylius_happy_cms_admin_page_builder_preview_url` (`GET /happy-cms-builder/{resource}/{id}/preview-url`).

The behaviour is the same when the admin and the front share their host. Every new service is declared with an alias
per interface (`PreviewUrlSignerInterface`, `PreviewUrlGeneratorInterface`, `SignedPreviewRequestValidatorInterface`)
and can be overridden.

New option, lifetime of the signed URL in seconds (default `300`, minimum `1`). The URL only has to cover the loading
of the preview:

```yaml
sylius_happy_cms:
    page_builder:
        preview_url_ttl: 300
```

What changes for a project:

- **Signed preview responses can be framed by the admin.** `X-Frame-Options` is removed and
  `Content-Security-Policy: frame-ancestors <admin origin>` is added. A policy that already defines `frame-ancestors`
  is left untouched: add the admin origin to it yourself. Every preview response (signed or not) gets
  `Cache-Control: private` and `X-Robots-Tag: noindex`.
- **A refused preview is a 403**, no longer a 500: `RouteRenderService` throws an `AccessDeniedHttpException` with the
  same message (`Access Denied to preview content document`). This also applies to the session-based preview.
- **The channel needs a `hostname` when the admin has its own host.** The preview URL is built from the route of the
  content, whose host comes from its channel. Without a hostname, the URL targets the admin host and the page builder
  shows "the preview did not answer" after 10 seconds.
- **Behind a proxy that terminates TLS, configure `trusted_proxies`.** The signature covers the scheme and the host of
  the URL, and the admin origin is read from the admin request. Without this setting, every signature is refused, or
  the preview targets the wrong origin.
- **A front script that reads `window.top` or `window.parent`** throws a cross-origin error in the preview when the
  hosts differ. Read `window.location` instead.
- The `admin_happy_cms_content_builder` firewall is no longer needed by the page builder. Keep it for the
  session-based preview links (`happy_cms_path(page, true)`).

See [docs/usage/preview.md](docs/usage/preview.md#signed-preview-of-the-page-builder).

### Page builder preview: empty block placeholder, minimal height and translated labels

In the page builder preview, every block stays identifiable and editable. No action is required, but a project that
customised the preview may need to adapt:

- **The fixed `min-height: 150px` of `.content-block-wrapper` is replaced by CSS variables** set on the wrapper by the
  preview agent: `--hcms-block-min-height` (edit button height plus a gap above and below) and
  `--hcms-block-state-min-height` (state badge, button and gaps, for unpublished and deleted blocks). They rely on
  `--hcms-block-gap`, `--hcms-edit-button-height` and `--hcms-state-badge-height`. Override them with
  a selector more specific than `.content-block-wrapper` (for example `body .content-block-wrapper`) to change the
  heights. The edit button and the state badge now have a fixed height, so they
  are never cut.
- **New placeholder for a block that renders nothing visible.** `PreviewOverlayRenderer::wrap()` adds a hidden
  `.content-block-empty-placeholder` (icon, name of the block type and a short notice) after the block content. The
  preview agent measures the rendered content in the browser and adds the class `is-empty` to the wrapper to show it.
  The wrapper also gets a `data-block-name` attribute. A block that is empty and unpublished or deleted shows its
  badge and its button on the right, so the name stays readable.
- **`PreviewOverlayRenderer::wrap()` has three new optional parameters** after the five existing ones: `$blockName`,
  `$blockIcon` and `?PreviewLabels $labels`. Existing calls keep working. A project that decorates or overrides
  `wrap()` should accept them and forward them. A project that overrides the `Helper` service gets a new optional
  fifth constructor argument, `?PreviewLabelsProviderInterface`.
- **The preview texts are translated in the language of the admin**, from the first render. The signed URL carries the
  admin locale in the new `_hcms_admin_locale` parameter (optional: an older URL falls back on the language of the
  request). The keys are `sylius_happy_cms.page_builder.edit_block` and
  `sylius_happy_cms.page_builder.preview_overlay.unpublished_block`, `.deleted_block` and `.empty_block`, in the
  `messages` domain: override them in your translations. The name of the block type (`getName()`) is translated in the
  same language. The service `PreviewLabelsProviderInterface` can be overridden.
- A project whose block templates rely on the 150px minimal height, or that styles `.content-block-wrapper` itself,
  should check the preview of its blocks.

See [docs/usage/preview.md](docs/usage/preview.md#empty-blocks-and-minimal-height).

### Page builder: resizable editor panel

The editor panel of the page builder can be resized by dragging its left edge, or with the keyboard (arrows, Home,
End, Enter). The width stays between 360px and 60px to the right of the start of the preview, and each browser keeps it
in `localStorage` (key `happy-cms.page-builder.editor-width`). No action is required, but:

- **Run `assets:install`** after the update: the compiled assets of `Resources/public` changed.
- **A project that overrides `templates/admin/page_builder/content.html.twig`** keeps a fixed 820px panel until it
  adds the handle as the first child of `.page-builder__editor-panel`:

  ```twig
  <div class="page-builder__editor-resize-handle"
       data-page-builder-target="editorResizeHandle"
       role="separator"
       aria-orientation="vertical"
       tabindex="0"
       aria-label="{% trans %}sylius_happy_cms.page_builder.resize_panel{% endtrans %}"
       title="{% trans %}sylius_happy_cms.page_builder.resize_panel{% endtrans %}"></div>
  ```

- **The panel width is now the CSS variable `--hcms-editor-width`** (default `820px`, `min-width: 360px`). A project
  that set the width of `.page-builder__editor-panel` in its own CSS should set this variable instead.

## 2.3.4

### Bug fix: a new menu gets its root item without a `sylius_happy_cms.menu_item` resource

`MenuCreationListener` read the menu item class only from the `sylius_happy_cms.menu_item` resource. An application
that declares its menu items under another resource name got an `Undefined array key` warning on each new menu (an
exception in the debug and test environments), and no root item.

The listener now falls back to the `menu.menu_item.menu_item_model` setting. Set it to your menu item entity:

```yaml
sylius_happy_cms:
    menu:
        menu_item:
            menu_item_model: App\Entity\Menu\MenuItem
```

The resource still comes first. The plugin's default model is a mapped superclass: when the setting keeps it, a new
menu has no root item, as before, but without the warning.
### New event: `ContentPublishedEvent` when the page builder publishes content

Publishing in the page builder (`?publish=1&locales[]=…`) copied the drafts of the blocks to their published data
and saved them, without telling anyone: a project could not purge the HTTP cache of the page or reindex it. The page
builder now dispatches `Adeliom\SyliusHappyCMSPlugin\Event\PageBuilder\ContentPublishedEvent` after saving, with
the entity (`getEntity()`) and the published locales (`getLocales()`).

```php
#[AsEventListener]
public function __invoke(ContentPublishedEvent $event): void
{
    // purge the cache of $event->getEntity()'s page
}
```

`PageBuilderController` takes an optional `EventDispatcherInterface` as its last constructor argument, autowired by
the plugin's service definition. Nothing listens by default.

### Bug fix: a content block keeps the anchor given by a render listener

`happy_cms_content_block_render()` always set `settings.attr_id` to `content-block-<id>`, after the
`happy_cms_block.render_block` event: an anchor set by a listener of that event was overwritten, so the links to it
broke. The anchor is now `content-block-<id>` only when the block has none, as the JSON block renderer already does
with `block-<n>`.

### Bug fix: the route controller of a content document receives the whole request

A content document with a route controller (`CmsRoutableInterface::getRouteController()`) is rendered by that
controller through a sub-request. The sub-request only carried `contentDocument` and `request`: the query string
(`?page=2`, `?happy_cms_preview=1`) and the routing attributes (`_route`, `_route_params`, `routeDocument`) were lost.
It now carries the attributes and the query string of the request, plus `contentDocument` and `request` as before.

### Bug fix: the route indexer recognises the entities by identity and forgets them after the flush

`EntityRouteIndexer` compared the entities it had already indexed by value (`in_array()` without `strict`). With an
entity made by `make:happy-cms:generate-cms-model` (translations first), indexing two entities in the same flush
failed with `Nesting level too deep - recursive dependency?`. It compares them by identity now.

It also never emptied that list: in a long process (Messenger worker, console command, functional test), an entity
saved a second time kept its old routes. The list is emptied when the flush is over, through a new `postFlush`
listener tag on `sylius.happy_cms.plugin.listener.entity_route_indexer`. If your application redefines this service,
add the tag:

```yaml
    tags:
        - { name: 'doctrine.event_listener', event: 'postFlush', connection: 'default' }
```

### Bug fix: `happycms:migrate:content-to-blocks` publishes the blocks without `block_published`

The command created a block without `block_published` key as unpublished (`publishedData` null): a page migrated from
such a content showed none of its blocks. The JSON content had no unpublished state before the page builder, so this
block was shown; it is now migrated as published. A block with `block_published: '1'` is published and a block with
any other value stays unpublished, as before.

### New option: skip the JSON blocks that fail to render

```yaml
sylius_happy_cms:
    block_render:
        swallow_render_errors: true # default: false
```

With the option enabled, an exception raised while rendering a block with `happy_cms_block_render()` or
`Helper::renderBlock()` (block template, `happy_cms_block.render_block` listener) is logged at error level
(`Failed to render the block "{block_type}" at position "{position}". The block has been skipped.`, with the block
type, position and exception) and the block renders nothing instead of failing the page. Typically set in `when@prod`.
Nothing changes when the option is not set. The `Helper` constructor gets two new optional last arguments,
`bool $swallowRenderErrors = false` and `?LoggerInterface $logger = null`, passed by name by the service definition
(`$logger: '@?logger'`).

### New option: block templates receive the context of the calling template

```yaml
sylius_happy_cms:
    block_render:
        inherit_context: true # default: false
```

When enabled, the templates of the blocks rendered by `happy_cms_block_render()` (blocks stored as JSON) receive the
context of the calling template (`page`, `resource`, loop variables…), overridden by the block variables (`block`,
`blockType`, `preview`, `settings`), themselves overridden by the third argument, like the rendering functions of
EasyEditor did. Nothing changes when the option is not set. See
[docs/blocks.md](docs/blocks.md#blocks-stored-as-json-flexible-content-field).

Related changes, without effect when the option is not set:

- `happy_cms_block_render()` is now declared with `needs_context` and calls the new
  `Helper::renderBlockInContext(array $context, array $data, bool $preview = false, array $extra = [])`. Templates
  call it with the same arguments as before. With the option disabled, `renderBlockInContext()` calls
  `Helper::renderBlock()`, whose signature is unchanged, so a project helper overriding `renderBlock()` keeps being
  used. With the option enabled, override `renderBlockInContext()` instead.
- The `Adeliom\SyliusHappyCMSPlugin\Factory\Block\Helper` constructor gets a new optional last argument,
  `bool $inheritContext = false`. The service keeps its four positional arguments and gets `$inheritContext` by
  name. A project that redefines the service keeps the legacy behaviour.

### New: block metadata declared with `#[AsBlock]` / `#[AsSharedBlock]`

Optional, nothing changes for existing blocks: `AbstractBlock` and `AbstractSharedBlockType` are unchanged. A block
can declare its metadata with the new `#[AsBlock]` / `#[AsSharedBlock]` attributes instead of the metadata methods,
read by `BlockAttributeMetadataTrait` / `SharedBlockAttributeMetadataTrait` (to use in the block or in your base block
class), see [docs/blocks.md](docs/blocks.md#declaring-the-metadata-with-asblock--assharedblock).
`#[AsSharedBlock(block: ContentBlock::class)]` makes a shared block take the metadata and the form (`buildBlock()`)
of a content block, injected by the container.

The attributes require `sylius_easy_crud.attributes.enabled: true`. The makers generate them (with the trait) only in
that case.

The traits only keep `AbstractBlock` / `AbstractSharedBlockType` unchanged in 2.x. They are not deprecated (no
deprecation is reported when a block using them is loaded), since they are the only way to read the attributes in 2.x.
In 2.4, the abstract classes read the attributes themselves and the traits are removed: delete the
`use BlockAttributeMetadataTrait;` / `use SharedBlockAttributeMetadataTrait;` lines when upgrading.

### Media manager global search restored

The `media.global_search` route pointed to `MediaController::globalSearch()`, whose body was commented out: every call
failed. It now searches the folders and media of the whole library by name, paginated like `get-files`: `?q=` (or
`?search=`, at least 2 characters), `type` (`all`, `media`, `folder`), `folder` (sub-folders of a folder), `types[]`
(media categories) and `page`. Every item carries `folder_id`, `dir_path` and `breadcrumb`. See
[the media documentation](docs/medias.md#global-search). Bug fix, no option.

### `sylius_happy_cms.media` Twig global built from the application configuration

The Twig global `sylius_happy_cms.media`, read by the media manager templates (`base_url`, `hide_files_ext`,
`extended_mimes`, `enable_broadcasting`, `enable_generating_alts`, `locales`...), was built in `prepend()` from the
configuration of a `media` extension that does not exist: it always held the plugin defaults (`base_url: '/'`,
`storage_name: 'default.storage'`...), whatever the application configured. It now holds the `sylius_happy_cms.media`
configuration of the application (parameters such as `%front_url%` are resolved with the Twig configuration; on a
value only valid once resolved, e.g. an environment variable in a constrained node, the defaults are exposed).
Templates of the application reading `sylius_happy_cms.media.*` get the configured values. Bug fix, no option.

### New `MediaManager::createMediaFromSource()`, name of a data URI source kept

`MediaManager::createMediaFromSource(string|File $source, FolderInterface|string|null $folder = null, ?string $name = null, array $metas = [])`
creates a media in a folder entity or a folder path, with metas (alternative text...) merged into the detected ones
before the save, and keeps the name given for a data URI source. `createMedia($source, $path, $name)` is unchanged
(same signature, so subclasses overriding it keep working).

```diff
-$media = $mediaManager->createMedia($file, $folder->getPath());
-$media->setMetas(array_merge($media->getMetas(), ['alt' => 'Front door']));
-$mediaManager->save($media);
+$media = $mediaManager->createMediaFromSource($file, $folder, metas: ['alt' => 'Front door']);
```

`createMedia()` used to ignore the `$name` of a data URI source (a random name was used), including for the media
manager upload of an edited image. This was a bug: like every other source, a data URI given with a name now gets that
name and slug, without configuration. Without a name, it still gets a random one.

### New options: upload types, original extension

```yaml
sylius_happy_cms:
    media:
        allowed_mime_types: [...]        # default: FileValidator::DEFAULT_ALLOWED_MIME_TYPES
        allowed_extensions: [...]        # default: FileValidator::DEFAULT_ALLOWED_EXTENSIONS
        keep_original_extension: true    # default
```

- `allowed_mime_types` / `allowed_extensions`: the upload whitelists of `FileValidator`, hard-coded until now (no
  avif, ico, json...). A configured list replaces the default one. Dangerous extensions, magic bytes and double
  extensions are still checked. `FileValidator` takes the lists as optional constructor arguments; its former
  private constants are now public as `DEFAULT_ALLOWED_MIME_TYPES` / `DEFAULT_ALLOWED_EXTENSIONS`.
- `keep_original_extension` (default `true`): a new media keeps the extension of the uploaded file name (or of the
  image URL) in its slug, when that extension is allowed (`allowed_extensions`, never a dangerous one). Until now the
  extension was derived from the MIME type detected from the content (`photo.jpg` became `photo.jpeg`, `prices.csv`
  became `prices.txt`): set the option to `false` to keep that behaviour. Existing media are not renamed. The stored
  MIME type is still the one detected from the content, never the one sent by the browser.

### Bug fix: `media_meta` returns the metas as stored, oEmbed rendering fixed

`media_meta(media, key)` called `Media::getMeta()`, which only returns strings: `media|media_meta('dimensions')` or
`media|media_meta('code')` were `null`. The filter now calls the new `MediaRuntime::mediaMetaValue()`, which returns
the meta as stored (any type, `$default` of any type). `MediaRuntime::mediaMeta()` keeps its signature and behaviour.
`media|media_meta` without key (every meta) is unchanged.

Bug fix, no option: `happy_cms_media()` of an oEmbed media rendered an empty block (the `code` meta is an array that
the template reads as `options.html` / `options.ratio`). The code array is now passed to the template (`html`,
`width`, `height`, `ratio`), as EasyMedia did; a string `code` (older imports) is passed as `html` too.

### New option: complete prototypes in the flexible content field

`FlexibleContentField::completePrototypes()` (form option `complete_prototypes` of `BlockCollectionType`, default
`false`) renders all the fields of a block in its prototype, so a new block can be filled before the first save. The
default prototypes are unchanged (technical fields and a "please save" notice).

Fixed without option: the flexible content form theme no longer fails ("Impossible to access an attribute "name" on a
null variable") on a stored block whose type is not in the allowed list of the field; the block is rendered under its
class name.

### New option: URL pattern of the CMS routes

```yaml
sylius_happy_cms:
    routing:
        # default, the current routes
        url_pattern: '/{{locale}}{{calculated_static_prefix}}{{current_entity_path}}'
```

The pattern must contain `{{current_entity_path}}`. Remove `{{locale}}` for URLs without locale prefix. Changing it
does not rewrite the stored routes: re-save the routable entities afterwards.

`EntityRouteIndexer`: `manageRoutes()`, `computeRoutes()` and `rewriteOtherStaticPrefix()` are now `protected` (were
`private`); the constructor takes two new optional arguments (`$urlPattern`, `$collapseSlashes`): a service definition
overriding the indexer with the four original arguments keeps the current behaviour.

### Deprecated: not setting `sylius_happy_cms.routing.collapse_slashes`

```yaml
sylius_happy_cms:
    routing:
        collapse_slashes: true
```

With `true`, repeated slashes in a computed route path are collapsed (`/en_US//about` becomes `/en_US/about`, when a
`CalculateRouteStaticPrefixEvent` listener returns a path ending with `/`), so an empty placeholder never leaves a
`//` and the homepage of a pattern without `{{locale}}` is `/`. Not set or `false`, the path is kept as filled (a
deprecation is triggered). Stored routes are not rewritten when you opt in: re-save the routable entities whose path
contained `//`.

In 2.4 the option is removed and collapsing the repeated slashes is the only behaviour.

### The CMF route class comes from `sylius_happy_cms.route.route_model`

The plugin no longer sets the parameter `cmf_routing.dynamic.persistence.orm.route_class` to
`App\Entity\HappyCMS\Cmf\Route`: the CMF dynamic router now uses `sylius_happy_cms.route.route_model`.

- You can remove `cmf_routing.dynamic.persistence.orm.route_class` from your `parameters` when it has the same value as
  `route_model` (a project parameter still takes precedence).
- Without `route_model` (before `make:happy-cms:install`), the dynamic router is left out of the chain router: unknown
  URLs answer 404 instead of a 500 (`MappingException`).
- A route class that does not exist now fails the container build instead of answering 500 on every unknown URL.

### Fixed: renaming a path rewrites only the routes below it

When the path of an entity changes, the indexer updates the stored routes below its previous path. It used to load
every route and `str_replace()` the previous path in every route starting with it: renaming `/porte` also rewrote
`/portes-d-entree` into `/portails-d-entree`, and `/porte/porte-bois` into `/portail/portail-bois`.

The routes with exactly the previous path or below it at a `/` boundary are now selected by a query on the route
class (`cmf_routing.dynamic.persistence.orm.route_class`) instead of `findAll()`, then each one is recomputed from
its content, as when the content is saved (`CmsRoutableInterface::getRouteStaticPrefix()`,
`CalculateRouteStaticPrefixEvent`):

- `/porte/porte-bois`, a child page of `/porte`, becomes `/portail/porte-bois`;
- `/portes-d-entree` is unchanged (not below `/porte/`);
- `/porte/coulissante`, placed under a taxon `porte` (another type, same slug) by its `getRouteStaticPrefix()`, is
  unchanged: its path is still computed from the taxon;
- a route without routable content (not an online route of the indexer, content removed) has its leading prefix
  replaced.

`/` (homepage) is never used as a prefix. Each content below the path is loaded (`ContentRepository::findById()`).
Routes already rewritten by mistake are not repaired: check them.

`EntityRouteIndexer` has a new public method, `rewriteStaticPrefix()`, to update the routes below the path of a
parent of another type whose slug changed (call it outside of a Doctrine flush, once the parent has its new slug).
The protected `rewriteOtherStaticPrefix()` is replaced by `recomputeRoutesBelowStaticPrefix()`: a project overriding
it must override the new method.

### The media manager looks folders up on the Flysystem storage

`MediaManager::directoryExists()` asked the local disk (`public/{base_url}/{path}`). With an absolute `base_url` (CDN,
front domain) or a storage outside the public directory (S3, GCS…) it was always false: `folderByPath()` returned
`false`, `createMedia($source, 'a/b')` created the folders again on every call and moving a folder did nothing.

It now asks the storage (`FilesystemOperator::directoryExists()`), and `move()` moves a folder entry by entry
(`moveDirectory()`, protected): Flysystem moves files only, most adapters cannot rename a directory. Nothing to do with
a local storage in the public directory: the answer is the same, a folder move renames its files one by one.

### New command: `happycms:routes:index`

`happycms:routes:index` (`--class` repeatable, default every mapped routable root entity; `--batch-size`, default
100; `--dry-run`, with `-v` to list the computed routes; `--save-entities`) creates or updates the routes of the
routable entities already in the database. It writes the route tables only and does not save the entities (no
`updated_at` change, no update listener); `--save-entities` saves them as well.

`EntityRouteIndexer` has a new public method, `index()`, which computes and persists the routes of an entity without
flushing (the command uses it).

## 2.3.3

### Tom Select default theme no longer auto-imported (admin dark mode)

`assets/controllers.json` no longer enables the `tom-select/dist/css/tom-select.default.css` autoimport of
`@symfony/ux-autocomplete`. That stylesheet hard-codes a white `.ts-dropdown` background and, loaded after the
Sylius admin styles, overrode the Sylius Tom Select theme: select dropdowns (for example the shared block picker of
the page builder) stayed white in the admin dark mode.

If your application keeps its own `assets/controllers.json` (it takes precedence over the plugin one), apply the
same change, then rebuild the assets:

```diff
 "@symfony/ux-autocomplete": {
     "autocomplete": {
         "autoimport": {
-            "tom-select/dist/css/tom-select.default.css": true,
+            "tom-select/dist/css/tom-select.default.css": false,
```

If one of your own screens relies on that default theme outside the Sylius admin, keep it set to `true` and
override `.ts-dropdown` with the theme variables in your own stylesheet.

### New option: save flexible contents as a JSON list

A flexible content field (`FlexibleContentField`) used to be saved with the form names as keys (`{"3": …,
"a1b2-c3d": …}`, a JSON object) as soon as a block was moved, removed or added, with the positions written by the
admin script (`3`, `4`, …) and a block at position `0` moved to the end (`999`). With `save_as_list`, it is saved as a
list in display order, with positions renumbered `0`, `1`, `2`… (integers); entries without a numeric position go
after the others and rows without `block_type` are ignored.

```yaml
sylius_happy_cms:
    flexible_content:
        save_as_list: true
```

Not setting the option (or setting it to `false`) keeps the legacy save and triggers a deprecation. Templates
iterating over the content (`for block in content`) are not affected; code reading entries by key or by absolute
`position` value is. Existing rows are rewritten on their next save only: no migration is needed. The display order
is unchanged. In 2.4 the option is removed and flexible contents are always saved as a JSON list.

Fixed without option: a content stored as a JSON list (or as an object with numeric keys) no longer raises a
`TypeError` when its edit form is built or submitted.

`BlockCollectionType` is now a service (it receives the option as a new, optional constructor argument) and
`ResizeFormListener` takes a new, optional, last constructor argument `$saveAsList`.

### New option: 255-character media and folder slugs (`media.long_slugs`)

`Media::$slug` and `Folder::$slug` (mapped superclasses) are `VARCHAR(100)`, while the `name` they are derived from is
`VARCHAR(255)`: a file or folder name longer than 100 characters cannot be saved on MySQL in strict mode. The new
option maps both slugs at 255 characters:

```yaml
sylius_happy_cms:
    media:
        long_slugs: true
```

Not setting the option (or setting it to `false`) keeps the 100-character mapping and triggers a deprecation.
When you opt in, clear the cache and generate the migration of your own media and folder tables:

```bash
bin/console doctrine:migrations:diff
# ALTER TABLE <media table> CHANGE slug slug VARCHAR(255) NOT NULL
# ALTER TABLE <folder table> CHANGE slug slug VARCHAR(255) NOT NULL
```

Widening a `VARCHAR` keeps the data (MySQL may rebuild the table: plan it for large media tables). A slug length your
entity already overrides (`#[ORM\AttributeOverride]`) to another value than 100 is kept. If your database is already
at 255 (for instance because you ran the migration of a pre-release of this change), set the option to `true` so that
the mapping matches it.

In 2.4 the option is removed and 255-character slugs are the only behaviour.

## 2.3.2

### SEO Twig functions typed on `SeoInterface`

`seo_metas()` and `seo_title()` now accept any `Adeliom\SyliusHappyCMSPlugin\Entity\Seo\SeoInterface` (they used to
require the `Seo` class, a `TypeError` for any other implementation); `seo_title()` also accepts `null`.

If you extend `Adeliom\SyliusHappyCMSPlugin\Twig\Seo\SeoExtension` and override `renderSeoMetas()` or
`renderSeoTitle()`, widen the parameter types of your methods:

```diff
-public function renderSeoMetas(?Seo $seo): ?Markup
+public function renderSeoMetas(?SeoInterface $seo): ?Markup

-public function renderSeoTitle(string|Seo $seo): string
+public function renderSeoTitle(string|SeoInterface|null $seo): string
```

### New option: SEO templates

```yaml
sylius_happy_cms:
    seo:
        templates:
            metas: '@SyliusHappyCMSPlugin/front/seo/block-metas.html.twig'
            breadcrumb: '@SyliusHappyCMSPlugin/front/seo/block-breadcrumb.html.twig'
```

The defaults are the current templates. `SeoExtension` takes them as a new, optional, last constructor argument.

### Breadcrumb markup

`front/seo/block-breadcrumb.html.twig` now uses `https://schema.org/BreadcrumbList` and `https://schema.org/ListItem`,
keeps an absolute first link as is (it used to become `https:/host/`) and renders nothing when the breadcrumb is
empty. If you override this template, apply the same changes.

### New options: control the 404 redirections and the SEO Twig extension

Both default to `true` (current behaviour):

```yaml
sylius_happy_cms:
    seo:
        # seo_metas(), seo_title(), seo_breadcrumb() and the happy_cms_seo global
        enable_twig_extension: true
    redirect_route:
        # on a 404, redirect to the matching redirect route when it has a target
        enable_redirection: true
        # on a 404, record the unknown URL as a new redirect route (one row per URL and host)
        enable_not_found_recording: true
```

The two features of the 404 listener can be turned off independently:

| `enable_redirection` | `enable_not_found_recording` | Result |
|---|---|---|
| `true` | `true` | Current behaviour: redirections are served, unknown URLs are recorded. |
| `true` | `false` | Redirections configured in the admin are served, the `redirect_route` table no longer grows with crawler and typo URLs. |
| `false` | `true` | Unknown URLs are recorded, but nothing is redirected (collect the URLs first, enable the redirections later). |
| `false` | `false` | The listener `sylius.happy_cms.exception_listener` is not registered. |

If you removed `sylius.happy_cms.exception_listener` (both options to `false`) or the `twig.extension` tag of
`Adeliom\SyliusHappyCMSPlugin\Twig\Seo\SeoExtension` in a compiler pass, you can use these options instead.
With `enable_twig_extension: false`, the `SeoExtension` service stays defined (for its constants and for
your own services) but its functions are no longer available in Twig: override the plugin templates
that call them (`default_layout.html.twig`, `front/document/default.html.twig`, `front/seo/*`,
`front/template_block/seo_metas.html.twig`) or provide functions with the same names.

### Admin routes no longer hard-code `/admin`

The plugin admin routes no longer contain `/admin` in their path:

- `sylius_happy_cms_admin_shared_block_select`, `sylius_happy_cms_admin_menu_item_index`,
  `sylius_happy_cms_admin_page_clear_cache`, `sylius_happy_cms_admin_page_builder`,
  `sylius_happy_cms_admin_page_builder_block_edit` moved to `config/routes/admin.yaml`;
- the 18 media manager routes (`media.*`) are in `config/routes/media_admin.php`.

`config/routes.yaml` is kept as the backward compatible entry point: it imports these files with
`prefix: '/%sylius_admin.path_name%'`.

- **You import `config/routes.yaml` and use the default admin path (`/admin`)**:
  nothing changes, same route names and same paths.
- **You changed `SYLIUS_ADMIN_ROUTING_PATH_NAME`**: the routes now follow it (e.g. `/back-office/pages/clear-cache`)
  and are therefore covered by the admin firewall. Templates generate them with `path()`, so no change is
  expected in your code unless you hard-coded one of these URLs.
- **Your admin is served from another prefix or host**: import `@SyliusHappyCMSPlugin/config/routes/admin.yaml`,
  `@SyliusHappyCMSPlugin/config/routes/media_admin.php` and `@SyliusHappyCMSPlugin/config/routes/media_public.php`
  directly, instead of `config/routes.yaml`, with your own `prefix` / `host`.

`make:happy-cms:install` now generates `prefix: '/%sylius_admin.path_name%'` instead of `prefix: admin` for the
CRUD routes it writes in `config/routes.yaml`. Routes generated before keep working as they are.
`make:happy-cms:generate-cms-model` prints the route configuration built by the easy-crud plugin
(`CrudMakerService::generateRoute()`), which follows the same rule from the easy-crud version that ships it.

### `MediaLoader` removed, media routes imported by `config/routes.yaml`

The `Adeliom\SyliusHappyCMSPlugin\Routing\MediaLoader` route loader has been removed. No action is required:
the media routes are now defined in `config/routes/media_admin.php` (media manager, `media.*`) and
`config/routes/media_public.php` (`media.file_download`, `/media/download/{path}`), and imported by the plugin
`config/routes.yaml` that your project already imports.

`MediaLoader` was registered for every route import of `type: attribute`, with a higher priority than the
Symfony attribute loaders: an import such as

```yaml
controllers:
    resource: ../src/Controller/
    type: attribute
```

returned the 18 media manager routes instead of the project's own controller routes. Those imports now load the
project routes.

- **You had removed the `routing.loader` tag of `MediaLoader`** (compiler pass) to get your attribute routes back:
  the workaround can be deleted.
- **The public route `media.file_download` is new**: `config/media/public_routes.php` was never loaded before. It is
  now registered, as `sylius_happy_cms.media.base_url` is `/media/download` by default. If you already define a
  route on this path, it takes precedence or conflicts depending on the import order.
- The route files moved from `config/media/routes.php` and `config/media/public_routes.php` to
  `config/routes/media_admin.php` and `config/routes/media_public.php`. Only matters if you imported them directly.

### New option: path of the media manager

`sylius_happy_cms.media.admin_path` sets the path of the media manager routes (`media.*`) below the prefix of their
import. The default, `happy-cms-media/medias`, keeps the current URLs: nothing to do.

```yaml
sylius_happy_cms:
    media:
        admin_path: medias   # media manager on /admin/medias/…
```

Leading and trailing `/` are removed (`/medias` and `medias` are the same). The routes are generated with `path()`, so templates and the media
manager JavaScript follow it.

## 2.3.1

### `agence-adeliom/sylius-easy-crud-plugin` ^2.3.2 is required

easy-crud 2.3.2 removes `CrudAdminFactory`, which the happy-cms Admins used. happy-cms now requires
`agence-adeliom/sylius-easy-crud-plugin: ^2.3.2`, and easy-crud 2.3.2 declares a Composer `conflict` with happy-cms < 2.3.1:
the two plugins must be updated together.

```bash
composer update agence-adeliom/sylius-easy-crud-plugin agence-adeliom/sylius-happy-cms-plugin
```

- **Your Admins only implement `configure*()` methods** (Admins generated by `make:happy-cms:install` or
  `make:happy-cms:generate-cms-model`): nothing to do, the new constructor arguments are autowired.
- **An Admin uses `$this->crudAdminFactory`**: use the property of the Admin instead.

  | Before | After |
  |---|---|
  | `$this->crudAdminFactory->getPropertyAccessor()` | `$this->propertyAccessor` |
  | `$this->crudAdminFactory->requestStack` | `$this->requestStack` |
  | `$this->crudAdminFactory->parameterBag` | `$this->parameterBag` |

- **An Admin overrides the constructor**: declare the new arguments of easy-crud's `AbstractFormType` and pass them
  to `parent::__construct()`.
- **A controller extending `SyliusCrudResourceController` calls `resetBuild()`**: remove the call, the method no
  longer exists.

See the [easy-crud 2.3.2 upgrade notes](https://github.com/agence-adeliom/sylius-easy-crud-plugin/blob/2.3.x/UPGRADE.md)
for the full list of changes (removed services, `CrudViewBuilder`, resource context).

`ConfigTranslatableDataMapper` and `ContentTranslatableDataMapper` now type their property accessor argument with
`PropertyAccessorInterface` instead of the concrete `PropertyAccessor`. Code that instantiates them keeps working.
