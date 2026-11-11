<?php
/**
 * Plugin Name: KRV Imagify: no WebP larger than original
 * Description: Imagify standard filter imagify_keep_large_next_gen=false (do not keep next-gen files heavier than the optimized original). Added 2026-11-11.
 */
add_filter( "imagify_keep_large_next_gen", "__return_false" );
