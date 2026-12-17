/**
 * Image resource files used to compress the output of the production environment
 * 图片压缩
 * https://github.com/anncwb/vite-plugin-imagemin
 */
import viteImagemin from 'vite-plugin-imagemin';

export default function configImageminPlugin() {
  const imageminPlugin = viteImagemin({
    // The supplied transparent brand mark contains metadata that optipng
    // cannot safely rewrite on macOS. Leave that source asset byte-for-byte
    // intact; all other emitted images continue through the optimiser.
    filter: (file) =>
      /\.(png|jpe?g|gif|bmp|svg)$/i.test(file) &&
      !/[\\/]logo\.[^\\/]+\.png$/i.test(file),
    gifsicle: {
      optimizationLevel: 7,
      interlaced: false,
    },
    optipng: {
      optimizationLevel: 7,
    },
    mozjpeg: {
      quality: 20,
    },
    // pngquant relies on a native binary that is not available in the
    // PHPStudy/macOS runtime. Keep optipng as the portable PNG optimiser so
    // production builds stay warning-free on every supported workstation.
    pngquant: false,
    svgo: {
      plugins: [
        {
          name: 'removeViewBox',
        },
        {
          name: 'removeEmptyAttrs',
          active: false,
        },
      ],
    },
  });
  return imageminPlugin;
}
