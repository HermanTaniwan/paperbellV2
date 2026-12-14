param([string[]]$PrinterNames=@('WF-C5790 Series(Network)','EPSON WF-C5390 Custom Color','Brother A5 Tray bawah','EPSON L3210 Series'))
$ErrorActionPreference='Stop'
$runner=Join-Path $PSScriptRoot '../tools/print-epson-pdf.ps1'
foreach($printerName in $PrinterNames){
 foreach($paper in @('A5','B5')){
  $backup=Join-Path ([IO.Path]::GetTempPath()) ('paperbell-normal-test-'+[guid]::NewGuid().ToString('N')+'.bin')
  $settings="1,simplex,noscale,paper=$paper,bin=7,3x"
  $result=(& $runner -PrinterName $printerName -Paper $paper -BackupPath $backup -Settings $settings -PdfPath 'unused.pdf' -Sumatra 'unused.exe' -NormalQuality -ValidateOnly)|ConvertFrom-Json
  $width,$height=if($paper -eq 'A5'){@(148,210)}else{@(182,257)}
  if($result.submitted -or $result.width_mm -ne $width -or $result.height_mm -ne $height -or $result.duplex -ne 1 -or $result.print_quality -eq -4 -or $result.restore_error){throw "$printerName $paper normal-quality validation failed"}
  if($result.settings -ne ($settings -replace 'bin=7',('bin='+$result.input_bin))){throw 'Print settings lost the page, copies, or selected paper'}
  if(Test-Path -LiteralPath $backup){throw 'Driver backup remained after restoration'}
  Write-Output "$printerName $paper normal quality validated; driver restored, no pages printed"
 }
}
