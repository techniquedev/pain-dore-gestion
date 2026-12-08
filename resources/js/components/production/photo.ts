const MAX_SIDE = 1600;

/** Réduit une photo de tablette (souvent plus de 5 Mo) avant l'envoi. En cas d'échec, la photo d'origine part telle quelle. */
export async function shrinkPhoto(file: File): Promise<File> {
    try {
        const image = await createImageBitmap(file);
        const ratio = Math.min(1, MAX_SIDE / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * ratio);
        canvas.height = Math.round(image.height * ratio);
        canvas.getContext('2d')?.drawImage(image, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));

        return blob && blob.size < file.size ? new File([blob], 'rebut.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file;
    }
}
