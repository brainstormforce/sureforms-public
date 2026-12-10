/**
 * Build a wp-admin URL.
 *
 * Built from the localized `srfm_admin.site_url` (get_site_url()), the same
 * base core's admin_url() uses, so it keeps the subdirectory WordPress core is
 * installed in (e.g. `/wp/wp-admin/`). Without it, the path stays
 * document-relative: every SureForms admin screen lives in wp-admin, so the
 * browser resolves it against the current admin URL. Never root-relative.
 *
 * @since x.x.x
 *
 * @param {string} path Path relative to wp-admin, e.g. `admin.php?page=x`.
 * @return {string} The admin URL.
 */
export const getAdminUrl = ( path = '' ) => {
	const relative = path.replace( /^\/+/, '' );
	const siteUrl = window.srfm_admin?.site_url;

	return siteUrl
		? `${ siteUrl.replace( /\/+$/, '' ) }/wp-admin/${ relative }`
		: relative;
};
