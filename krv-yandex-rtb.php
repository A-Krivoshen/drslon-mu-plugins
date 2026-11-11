<?php
/**
 * In-image Yandex RTB. Used to live in Clearfy "code in body".
 *
 * Not printed. Yandex answers /ads/meta/6903522 with 404 and
 * PAGE_DISABLED, and render() on every img logged INVALID_IMAGE_SIZE
 * for logos and thumbnails. Hook krv_yandex_rtb_inimage again only
 * after the unit R-A-6903522-2 is enabled in the Yandex cabinet.
 */
function krv_yandex_rtb_inimage(): void {
	if ( ! is_singular( 'post' ) ) {
		return;
	}
	?>
<!-- Yandex.RTB R-A-6903522-2 -->
<script>
window.addEventListener("load", () => {
    const minW = 320;
    const minH = 180;
    const render = (imageId) => {
        window.yaContextCb = window.yaContextCb || [];
        window.yaContextCb.push(() => {
            if (!window.Ya || !Ya.Context || !Ya.Context.AdvManager) return;
            Ya.Context.AdvManager.render({
                renderTo: imageId,
                blockId: "R-A-6903522-2",
                type: "inImage"
            });
        });
    };
    const images = Array.from(document.querySelectorAll(".drslon-single-content img")).filter((image) => {
        const w = image.naturalWidth || image.width || 0;
        const h = image.naturalHeight || image.height || 0;
        return w >= minW && h >= minH;
    });
    images.forEach((image) => {
        if (image.id) return;
        image.id = "yandex_rtb_R-A-6903522-2-" + Math.random().toString(16).slice(2);
        if (!image.complete) {
            image.addEventListener("load", () => render(image.id), { once: true });
        } else {
            render(image.id);
        }
    });
}, { once: true });
</script>
	<?php
}
