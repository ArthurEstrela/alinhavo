import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

/** QR code em imagem (para o DANFCE na tela e na impressão). */
export function QrCode({ texto, tamanho = 160 }: { texto: string; tamanho?: number }) {
    const [imagem, setImagem] = useState<string | null>(null);

    useEffect(() => {
        QRCode.toDataURL(texto, { margin: 0, width: tamanho * 2, errorCorrectionLevel: 'M' })
            .then(setImagem)
            .catch(() => setImagem(null));
    }, [texto, tamanho]);

    return imagem ? <img src={imagem} alt="QR code da NFC-e" style={{ width: tamanho, height: tamanho }} /> : null;
}
