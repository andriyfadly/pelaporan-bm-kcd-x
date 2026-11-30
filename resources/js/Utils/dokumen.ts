/** Unduh PDF dokumen yang baru disimpan; flash `dokumen_id` diisi controller. */
export const bukaPdfDokumen = (page: { props: Record<string, unknown> }): void => {
    const flash = page.props.flash as { dokumen_id?: string | null } | undefined;
    if (flash?.dokumen_id) {
        const link = document.createElement('a');
        link.href = `/pencatatan-bm/dokumen/${flash.dokumen_id}/pdf`;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }
};
