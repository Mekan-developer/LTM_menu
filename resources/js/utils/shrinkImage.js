// Уменьшает снимок в браузере перед отправкой: десять фото с телефона не помещаются
// в один запрос, а сервер всё равно ужимает их до 1200 px.
const toBlob = (canvas, type, quality) =>
    new Promise((resolve) => canvas.toBlob(resolve, type, quality));

export async function shrinkImage(file, maxSide = 1600, quality = 0.85) {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            maxSide / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        const context = canvas.getContext('2d');
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        let blob = await toBlob(canvas, 'image/webp', quality);
        // Часть браузеров не умеет писать WebP и отдаёт PNG — тогда JPEG на белом фоне.
        if (blob?.type !== 'image/webp') {
            context.globalCompositeOperation = 'destination-over';
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            blob = await toBlob(canvas, 'image/jpeg', quality);
        }
        if (!blob || blob.size >= file.size) return file;

        const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
        return new File(
            [blob],
            `${file.name.replace(/\.[^.]+$/, '')}.${extension}`,
            { type: blob.type },
        );
    } catch {
        // Не получилось прочитать — отправляем как есть, проверит сервер.
        return file;
    }
}
