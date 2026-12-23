<?php
declare(strict_types=1);

namespace Coco;

final class PdfHelper
{
    private static function esc(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $s = $converted !== false ? $converted : $text;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    public static function buildInvoicePdf(array $inv, array $student, array $parent, array $cls): string
    {
        $items = is_string($inv['items'] ?? null)
            ? (json_decode($inv['items'], true) ?: [])
            : ($inv['items'] ?? []);

        $logoJpg = null;
        $logoW = 0;
        $logoH = 0;
        $logoPath = dirname(__DIR__) . '/assets/logo-coco.png';
        if (file_exists($logoPath) && function_exists('imagecreatefrompng') && function_exists('imagejpeg')) {
            $im = @imagecreatefrompng($logoPath);
            if ($im) {
                $logoW = imagesx($im);
                $logoH = imagesy($im);
                $bg = imagecreatetruecolor($logoW, $logoH);
                $white = imagecolorallocate($bg, 255, 255, 255);
                imagefill($bg, 0, 0, $white);
                imagecopy($bg, $im, 0, 0, 0, 0, $logoW, $logoH);
                ob_start();
                imagejpeg($bg, null, 90);
                $logoJpg = ob_get_clean();
                imagedestroy($bg);
                imagedestroy($im);
            }
        }

        $s = [];
        // Barre d'accent fine en haut
        $s[] = "0.11 0.24 0.36 rg 0 836 595 6 re f";

        // En-tête harmonisé : Logo (62x62) + Identité COCO à gauche | FACTURE + Statut à droite
        $titleX = $logoJpg ? 118 : 45;
        if ($logoJpg) {
            $s[] = "q 62 0 0 62 45 752 cm /Im1 Do Q";
        }
        $s[] = "0.11 0.24 0.36 rg BT /F2 14 Tf {$titleX} 796 Td (" . self::esc('COCO') . ") Tj ET";
        $s[] = "0.35 0.40 0.46 rg BT /F1 9.5 Tf {$titleX} 781 Td (" . self::esc('La Crèche & Le Préscolaire') . ") Tj ET";
        $s[] = "0.48 0.53 0.59 rg BT /F1 8.5 Tf {$titleX} 767 Td (" . self::esc('Dakar, Sénégal · +221 33 824 15 00') . ") Tj ET";
        $s[] = "0.48 0.53 0.59 rg BT /F1 8.5 Tf {$titleX} 755 Td (" . self::esc('direction@coco-lacreche.com') . ") Tj ET";

        $s[] = "0.11 0.24 0.36 rg BT /F2 16 Tf 455 796 Td (" . self::esc('FACTURE') . ") Tj ET";
        $s[] = "0.35 0.40 0.46 rg BT /F1 9 Tf 455 781 Td (" . self::esc((string) ($inv['number'] ?? '')) . ") Tj ET";

        $status = (string) ($inv['status'] ?? 'Impayée');
        if ($status === 'Payée') {
            $s[] = "0.91 0.97 0.93 rg 455 756 95 18 re f";
            $s[] = "0.13 0.53 0.28 rg BT /F2 8.5 Tf 478 762 Td (" . self::esc('PAYÉE') . ") Tj ET";
        } else {
            $s[] = "0.99 0.94 0.93 rg 455 756 95 18 re f";
            $s[] = "0.72 0.22 0.20 rg BT /F2 8.5 Tf 474 762 Td (" . self::esc('IMPAYÉE') . ") Tj ET";
        }

        // Séparateur horizontal
        $s[] = "0.88 0.90 0.93 RG 0.8 w 45 738 m 550 738 l S";

        // Deux blocs d'information homogènes (hauteur 96pt, espacement uniforme)
        $s[] = "0.97 0.98 0.99 rg 45 626 245 96 re f";
        $s[] = "0.87 0.89 0.92 RG 0.7 w 45 626 245 96 re S";
        $s[] = "0.97 0.98 0.99 rg 305 626 245 96 re f";
        $s[] = "0.87 0.89 0.92 RG 0.7 w 305 626 245 96 re S";

        $stuName = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
        $s[] = "0.45 0.50 0.56 rg BT /F2 8 Tf 58 706 Td (" . self::esc('ÉLÈVE & SCOLARITÉ') . ") Tj ET";
        $s[] = "0.12 0.14 0.18 rg BT /F2 10.5 Tf 58 688 Td (" . self::esc($stuName) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 58 671 Td (" . self::esc('Matricule : ' . ($student['matricule'] ?? '')) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 58 655 Td (" . self::esc('Classe : ' . ($cls['name'] ?? '')) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 58 639 Td (" . self::esc('Année scolaire : ' . ($student['school_year'] ?? '2026-2027')) . ") Tj ET";

        $s[] = "0.45 0.50 0.56 rg BT /F2 8 Tf 318 706 Td (" . self::esc('FACTURATION & RESPONSABLE') . ") Tj ET";
        $s[] = "0.12 0.14 0.18 rg BT /F2 10.5 Tf 318 688 Td (" . self::esc((string) ($parent['full_name'] ?? '')) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 318 671 Td (" . self::esc('Téléphone : ' . ($parent['phone'] ?? '')) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 318 655 Td (" . self::esc('Période : ' . ($inv['month'] ?? '')) . ") Tj ET";
        $s[] = "0.32 0.36 0.42 rg BT /F1 9 Tf 318 639 Td (" . self::esc('Échéance : ' . ($inv['due_date'] ?? '')) . ") Tj ET";

        // Tableau comptable sobre et unifié
        $y = 576;
        $s[] = "0.94 0.96 0.98 rg 45 {$y} 505 26 re f";
        $s[] = "0.11 0.24 0.36 RG 1 w 45 {$y} m 550 {$y} l S";
        $s[] = "0.11 0.24 0.36 rg BT /F2 9 Tf 58 " . ($y + 9) . " Td (" . self::esc('DÉSIGNATION') . ") Tj ET";
        $s[] = "0.11 0.24 0.36 rg BT /F2 9 Tf 460 " . ($y + 9) . " Td (" . self::esc('MONTANT') . ") Tj ET";

        $y -= 26;
        foreach ($items as $idx => $it) {
            if ($idx % 2 === 1) {
                $s[] = "0.98 0.98 0.99 rg 45 {$y} 505 25 re f";
            }
            $s[] = "0.89 0.91 0.94 RG 0.5 w 45 {$y} m 550 {$y} l S";
            $label = (string) ($it['label'] ?? 'Élément');
            $amt = number_format((int) ($it['amount'] ?? 0), 0, ',', ' ') . ' FCFA';
            $s[] = "0.15 0.17 0.21 rg BT /F1 9.5 Tf 58 " . ($y + 8) . " Td (" . self::esc($label) . ") Tj ET";
            $s[] = "0.15 0.17 0.21 rg BT /F2 9.5 Tf 460 " . ($y + 8) . " Td (" . self::esc($amt) . ") Tj ET";
            $y -= 25;
        }

        // Ligne Total intégrée au tableau
        $y -= 3;
        $s[] = "0.95 0.96 0.98 rg 45 {$y} 505 28 re f";
        $s[] = "0.11 0.24 0.36 RG 1.2 w 45 " . ($y + 28) . " m 550 " . ($y + 28) . " l S";
        $s[] = "0.87 0.89 0.92 RG 0.7 w 45 {$y} m 550 {$y} l S";
        $totalFmt = number_format((int) ($inv['total'] ?? 0), 0, ',', ' ') . ' FCFA';
        $s[] = "0.11 0.24 0.36 rg BT /F2 10.5 Tf 58 " . ($y + 9) . " Td (" . self::esc('TOTAL À PAYER') . ") Tj ET";
        $s[] = "0.11 0.24 0.36 rg BT /F2 11 Tf 455 " . ($y + 9) . " Td (" . self::esc($totalFmt) . ") Tj ET";

        // Bloc règlement + pied de page rapproché du contenu
        $y -= 30;
        if (!empty($inv['payment_method'])) {
            $s[] = "0.25 0.28 0.33 rg BT /F1 9 Tf 45 {$y} Td (" . self::esc('Mode de règlement : ' . $inv['payment_method'] . '  ·  Payée le : ' . ($inv['paid_at'] ?? '')) . ") Tj ET";
            $y -= 24;
        } else {
            $s[] = "0.42 0.47 0.53 rg BT /F1 8.5 Tf 45 {$y} Td (" . self::esc('Modes de règlement acceptés : Wave, Orange Money, Espèces, Virement bancaire.') . ") Tj ET";
            $y -= 24;
        }

        $s[] = "0.88 0.90 0.93 RG 0.6 w 45 {$y} m 550 {$y} l S";
        $y -= 16;
        $s[] = "0.48 0.53 0.59 rg BT /F1 8.5 Tf 45 {$y} Td (" . self::esc('COCO — La Crèche & Le Préscolaire · Dakar, Sénégal · Merci de votre confiance.') . ") Tj ET";

        $stream = implode("\n", $s);

        $xobj = $logoJpg ? " /XObject << /Im1 7 0 R >>" : "";
        $objs = [];
        $objs[] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n";
        $objs[] = "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n";
        $objs[] = "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >>{$xobj} >> >> endobj\n";
        $objs[] = "4 0 obj << /Length " . strlen($stream) . " >> stream\n{$stream}\nendstream endobj\n";
        $objs[] = "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >> endobj\n";
        $objs[] = "6 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >> endobj\n";
        if ($logoJpg) {
            $objs[] = "7 0 obj << /Type /XObject /Subtype /Image /Width {$logoW} /Height {$logoH} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($logoJpg) . " >> stream\n{$logoJpg}\nendstream endobj\n";
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objs as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";
        return $pdf;
    }
}
