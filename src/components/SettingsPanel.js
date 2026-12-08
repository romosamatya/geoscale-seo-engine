import React, { useEffect, useState } from 'react';

const { root, nonce, siteUrl: localizedSiteUrl } = window.geoscaleApiData || {
    root: '',
    nonce: '',
    siteUrl: '',
};

const SettingsPanel = () => {
    const [settings, setSettings] = useState({
        url_prefix: 'locations',
        enable_sitemap: true,
        enable_schema: true,
        schema_type: 'LocalBusiness',
        enable_opengraph: true,
        enable_block_placeholders: true,
        enable_breadcrumbs_schema: true,
        breadcrumb_parent_label: '',
        breadcrumb_parent_url: '',
        default_title_template: '',
        default_desc_template: '',
    });
    const [siteUrl, setSiteUrl] = useState(localizedSiteUrl || '');
    const [sitemapUrl, setSitemapUrl] = useState('');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        fetch(`${root}geoscale/v1/settings`, {
            headers: { 'X-WP-Nonce': nonce },
        })
            .then((res) => res.json())
            .then((data) => {
                if (data.settings) {
                    setSettings((prev) => ({ ...prev, ...data.settings }));
                }
                if (data.site_url) setSiteUrl(data.site_url);
                if (data.sitemap_url) setSitemapUrl(data.sitemap_url);
                setLoading(false);
            })
            .catch((err) => {
                setNotice({ type: 'error', text: err.message || 'Failed to load settings.' });
                setLoading(false);
            });
    }, []);

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setNotice(null);

        try {
            const response = await fetch(`${root}geoscale/v1/settings`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce,
                },
                body: JSON.stringify(settings),
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Failed to save settings.');
            }
            if (data.settings) {
                setSettings(data.settings);
            }
            setNotice({ type: 'success', text: data.message || 'Settings saved successfully.' });
        } catch (err) {
            setNotice({ type: 'error', text: err.message });
        } finally {
            setSaving(false);
        }
    };

    const normalizedSiteUrl = siteUrl ? `${siteUrl.replace(/\/+$/, '')}/` : '/';
    const previewPrefix = (settings.url_prefix || 'locations').replace(/^\/+|\/+$/g, '') || 'locations';

    if (loading) {
        return (
            <div style={{ background: '#fff', padding: '20px', border: '1px solid #ccd0d4' }}>
                <p>Loading SEO & routing settings...</p>
            </div>
        );
    }

    return (
        <div style={{ display: 'grid', gap: '20px' }}>
            <div style={{ background: '#fff', padding: '20px', border: '1px solid #ccd0d4', boxShadow: '0 1px 1px rgba(0,0,0,.04)' }}>
                <h2 style={{ marginTop: 0 }}>Settings & SEO</h2>

                {notice && (
                    <div
                        style={{
                            color: notice.type === 'error' ? '#d63638' : '#00a32a',
                            padding: '10px 12px',
                            background: notice.type === 'error' ? '#fcf0f1' : '#edf8f1',
                            borderLeft: `4px solid ${notice.type === 'error' ? '#d63638' : '#00a32a'}`,
                            marginBottom: '15px',
                        }}
                    >
                        {notice.text}
                    </div>
                )}

                <form onSubmit={handleSave}>
                    <table className="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label htmlFor="geoscale-url-prefix">URL Base Prefix</label>
                                </th>
                                <td>
                                    <input
                                        id="geoscale-url-prefix"
                                        type="text"
                                        className="regular-text"
                                        value={settings.url_prefix}
                                        onChange={(e) => setSettings({ ...settings, url_prefix: e.target.value })}
                                        placeholder="locations"
                                    />
                                    <p className="description">
                                        Live preview: <code>{normalizedSiteUrl}{previewPrefix}/example-slug/</code>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">XML Sitemap</th>
                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settings.enable_sitemap)}
                                            onChange={(e) => setSettings({ ...settings, enable_sitemap: e.target.checked })}
                                        />{' '}
                                        Register GeoScale routes in WordPress core XML sitemaps
                                    </label>
                                    {settings.enable_sitemap && sitemapUrl && (
                                        <p className="description">
                                            Sitemap URL:{' '}
                                            <a href={sitemapUrl} target="_blank" rel="noreferrer">
                                                {sitemapUrl}
                                            </a>
                                        </p>
                                    )}
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Structured Data (JSON-LD)</th>
                                <td>
                                    <label style={{ display: 'block', marginBottom: '8px' }}>
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settings.enable_schema)}
                                            onChange={(e) => setSettings({ ...settings, enable_schema: e.target.checked })}
                                        />{' '}
                                        Output dynamic Schema.org JSON-LD markup on virtual routes
                                    </label>
                                    {settings.enable_schema && (
                                        <select
                                            value={settings.schema_type}
                                            onChange={(e) => setSettings({ ...settings, schema_type: e.target.value })}
                                        >
                                            <option value="LocalBusiness">LocalBusiness</option>
                                            <option value="Service">Service</option>
                                            <option value="WebPage">WebPage</option>
                                        </select>
                                    )}
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Social Meta Tags</th>
                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settings.enable_opengraph)}
                                            onChange={(e) => setSettings({ ...settings, enable_opengraph: e.target.checked })}
                                        />{' '}
                                        Output OpenGraph & Twitter Card tags (automatically defers to Yoast, Rank Math, or AIOSEO when active)
                                    </label>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Gutenberg Integration</th>
                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settings.enable_block_placeholders)}
                                            onChange={(e) => setSettings({ ...settings, enable_block_placeholders: e.target.checked })}
                                        />{' '}
                                        Enable <code>{'{field_name}'}</code> placeholders and shortcodes inside Gutenberg blocks
                                    </label>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Breadcrumb Schema</th>
                                <td>
                                    <label>
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settings.enable_breadcrumbs_schema)}
                                            onChange={(e) => setSettings({ ...settings, enable_breadcrumbs_schema: e.target.checked })}
                                        />{' '}
                                        Output <code>BreadcrumbList</code> JSON-LD structured data on virtual routes
                                    </label>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label htmlFor="geoscale-bc-label">Breadcrumb Hub Label</label>
                                </th>
                                <td>
                                    <input
                                        id="geoscale-bc-label"
                                        type="text"
                                        className="regular-text"
                                        value={settings.breadcrumb_parent_label}
                                        onChange={(e) => setSettings({ ...settings, breadcrumb_parent_label: e.target.value })}
                                        placeholder="Locations (auto-derived from URL prefix if blank)"
                                    />
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label htmlFor="geoscale-bc-url">Breadcrumb Hub URL</label>
                                </th>
                                <td>
                                    <input
                                        id="geoscale-bc-url"
                                        type="url"
                                        className="regular-text"
                                        value={settings.breadcrumb_parent_url}
                                        onChange={(e) => setSettings({ ...settings, breadcrumb_parent_url: e.target.value })}
                                        placeholder={`${normalizedSiteUrl}${previewPrefix}/`}
                                    />
                                    <p className="description">
                                        Optional landing page URL for the parent hub item in <code>[geoscale_breadcrumbs]</code> and schema.
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label htmlFor="geoscale-title-tpl">Fallback SEO Title Template</label>
                                </th>
                                <td>
                                    <input
                                        id="geoscale-title-tpl"
                                        type="text"
                                        className="large-text"
                                        value={settings.default_title_template}
                                        onChange={(e) => setSettings({ ...settings, default_title_template: e.target.value })}
                                        placeholder="e.g. Best Plumbing Services in {city_name}, {state}"
                                    />
                                    <p className="description">
                                        Used when a CSV row does not supply <code>seo_title</code> / <code>meta_title</code>.
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label htmlFor="geoscale-desc-tpl">Fallback Meta Description Template</label>
                                </th>
                                <td>
                                    <input
                                        id="geoscale-desc-tpl"
                                        type="text"
                                        className="large-text"
                                        value={settings.default_desc_template}
                                        onChange={(e) => setSettings({ ...settings, default_desc_template: e.target.value })}
                                        placeholder="e.g. Fast, reliable service in {city_name}. Call {local_phone} today."
                                    />
                                    <p className="description">
                                        Used when a CSV row does not supply <code>seo_description</code> / <code>meta_description</code>.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p className="submit">
                        <button type="submit" className="button button-primary" disabled={saving}>
                            {saving ? 'Saving...' : 'Save Settings'}
                        </button>
                    </p>
                </form>
            </div>

            <div style={{ background: '#fff', padding: '20px', border: '1px solid #ccd0d4', boxShadow: '0 1px 1px rgba(0,0,0,.04)' }}>
                <h3 style={{ marginTop: 0 }}>CSV SEO & Placeholder Quick Reference</h3>
                <p>
                    Include any of these recognized column names in your CSV to populate SEO tags, Schema.org markup, shortcodes, and{' '}
                    <code>{'{field_name}'}</code> block placeholders automatically:
                </p>
                <p style={{ lineHeight: '2' }}>
                    {[
                        'route_slug',
                        'seo_title',
                        'seo_description',
                        'city_name',
                        'state',
                        'local_phone',
                        'zip',
                        'country',
                        'lat',
                        'lng',
                        'service_name',
                    ].map((col) => (
                        <code key={col} style={{ marginRight: '8px', padding: '3px 6px' }}>
                            {col}
                        </code>
                    ))}
                </p>
                <p className="description">
                    Shortcode formatting example: <code>[geoscale field="population" format="number"]</code> (supports{' '}
                    <code>number</code>, <code>upper</code>, <code>lower</code>, <code>ucwords</code>).
                </p>

                <hr style={{ margin: '18px 0' }} />
                <h4 style={{ marginTop: 0 }}>Internal Linking &amp; Breadcrumbs Shortcodes</h4>
                <ul style={{ listStyle: 'disc', paddingLeft: '20px', lineHeight: '1.8' }}>
                    <li>
                        <code>[geoscale_links limit="12" columns="3" layout="grid" heading="Explore Other Cities in {'{state}'}"]</code>
                        {' '}— Renders an internal link directory (supports <code>filter_field="state" filter_value="current"</code>,{' '}
                        <code>layout="grid|list|pills"</code>, <code>orderby="random|slug|id"</code>).
                    </li>
                    <li>
                        <code>[geoscale_nearby limit="6" radius="50" unit="mi" heading="Nearby Service Areas"]</code>
                        {' '}— Ranks closest routes by Haversine distance when <code>lat</code>/<code>lng</code> exist, falling back cleanly to same state/region.
                    </li>
                    <li>
                        <code>[geoscale_breadcrumbs separator="/" group_field="state"]</code>
                        {' '}— Outputs accessible breadcrumb navigation paired with <code>BreadcrumbList</code> JSON-LD.
                    </li>
                </ul>
            </div>
        </div>
    );
};

export default SettingsPanel;
