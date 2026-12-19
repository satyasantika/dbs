<?php

namespace App\Support;

/**
 * Berkas persyaratan pendaftaran per jenis ujian (kode ExamType), sesuai daftar DBS.
 *
 * Sengaja di kode, bukan tabel: daftarnya jarang berubah dan tidak dikelola admin.
 * Berkas similarity dan publikasi tidak ada di sini karena dikerjakan fitur terpisah,
 * begitu pula pendaftaran sidang skripsi (belum didaftarkan, sehingga belum ditawarkan
 * di halaman mahasiswa).
 */
final class ExamRequirementCatalog
{
    /**
     * @var array<string, array<string, string>> kode jenis ujian => [kode berkas => label]
     */
    private const REQUIREMENTS = [
        'sempro' => [
            'exam_file' => 'Proposal',
            'sk_pembimbing' => 'SK pembimbing skripsi (yang masih berlaku)',
            'surat_pengajuan_judul' => 'Surat pengajuan judul',
            'catatan_bimbingan' => 'Bukti bimbingan sampai tahap sempro',
        ],
        'semhas' => [
            'sk_pembimbing' => 'SK pembimbing skripsi',
            'transkrip' => 'Transkrip nilai sementara',
            'surat_revisi_sempro' => 'Bukti revisi proposal',
            'exam_file' => 'File skripsi',
            'surat_keaslian_skripsi' => 'Surat keaslian skripsi',
            'catatan_bimbingan' => 'Bukti bimbingan sampai tahap semhas',
            'naskah_jurnal' => 'Manuscript artikel jurnal sesuai template',
            'surat_kesiapan_coauthor' => 'Surat kesiapan pembimbing sebagai co-author',
        ],
    ];

    /**
     * @return array<string, string> kode berkas => label (kosong bila jenis ujian belum bisa didaftarkan)
     */
    public static function for(?string $examTypeCode): array
    {
        return self::REQUIREMENTS[$examTypeCode ?? ''] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function examTypeCodes(): array
    {
        return array_keys(self::REQUIREMENTS);
    }
}
