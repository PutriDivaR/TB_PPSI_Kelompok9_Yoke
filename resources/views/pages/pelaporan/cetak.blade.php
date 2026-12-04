<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Penjualan dan Stok {{ $start }} sampai {{ $end }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { color: #172033; font: 14px Arial, sans-serif; margin: 24px; }
        h1 { margin: 8px 0; font-size: 25px; }
        .sheet { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; margin-top: 18px; font-size: 11px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; vertical-align: top; }
        .number { text-align: right; white-space: nowrap; }
        tr { break-inside: avoid; }
        thead { display: table-header-group; }
        button { cursor: pointer; padding: 8px 14px; }
        @media print {
            .controls { display: none; }
            .sheet { overflow: visible; }
            body { margin: 0; }
        }
    </style>
</head>
<body>
    <div class="controls">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
        <p>Pilih printer atau Simpan sebagai PDF di dialog cetak.</p>
    </div>
    <header>
        <strong>PT Yoke Food Industries Indonesia</strong>
        <h1>Laporan Penjualan dan Stok</h1>
        <p>{{ $start }} sampai {{ $end }} · {{ $scope }} · Satuan karton</p>
    </header>
    <div class="sheet">
        <table>
            <thead>
                <tr>
                    <th scope="col">Distributor</th>
                    <th scope="col">Produk / SKU</th>
                    <th scope="col">Sell-In</th>
                    <th scope="col">Sell-Out</th>
                    <th scope="col">Penerimaan baik</th>
                    <th scope="col">Stok fisik</th>
                    <th scope="col">Stok layak jual</th>
                    <th scope="col">Tanggal stok</th>
                    <th scope="col">Stok hasil hitung</th>
                    <th scope="col">Selisih</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row['distributor'] }}</td>
                        <td>{{ $row['produk'] }}<br>{{ $row['sku'] }}</td>
                        @foreach(['sell_in', 'sell_out', 'penerimaan_baik', 'stok_fisik', 'stok_layak_jual'] as $key)
                            <td class="number">{{ $row[$key] === null ? '—' : number_format($row[$key], 0, ',', '.') }}</td>
                        @endforeach
                        <td>{{ $row['tanggal_stok'] ?? '—' }}</td>
                        @foreach(['ekspektasi_layak_jual', 'selisih'] as $key)
                            <td class="number">{{ $row[$key] === null ? '—' : number_format($row[$key], 0, ',', '.') }}</td>
                        @endforeach
                        <td>{{ $row['status'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11">Tidak ada data pada filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
