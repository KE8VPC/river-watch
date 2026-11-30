param([string]$PhpPath='php')
$ErrorActionPreference='Stop'
$app=Split-Path $PSScriptRoot -Parent
$phpOptions=@()
# The development runtime is excluded from web packages. Hosted PHP uses its normal ini.
if($PhpPath -ne 'php'){
 $runtime=Split-Path (Resolve-Path $PhpPath) -Parent
 if(Test-Path (Join-Path $runtime 'ext')){
  $loaded=& $PhpPath -m
  $phpOptions=@('-d',('extension_dir='+ (Join-Path $runtime 'ext')))
  foreach($name in @('pdo_sqlite','curl','mbstring','gd','openssl','fileinfo')){if($loaded -notcontains $name){$phpOptions+=@('-d',('extension='+$name))}}
 }
}
function Invoke-Checked([string[]]$Arguments){
 $output=& $PhpPath @phpOptions @Arguments 2>&1
 if($LASTEXITCODE -ne 0 -or ($output -match 'Warning:|Fatal error:|Deprecated:')){throw ($output -join "`n")}
 return $output
}
Invoke-Checked @((Join-Path $app 'bin/preflight.php'))
foreach($folder in @('app','bin','public','tests')){
 foreach($file in Get-ChildItem (Join-Path $app $folder) -Filter '*.php'){$null=Invoke-Checked @('-l',$file.FullName)}
}
foreach($file in Get-ChildItem $PSScriptRoot -Filter '*.php'){
 $output=Invoke-Checked @($file.FullName);$output | Select-Object -Last 1
}
foreach($file in Get-ChildItem (Join-Path $app 'public') -Filter '*.js'){
 & node --check $file.FullName;if($LASTEXITCODE -ne 0){throw "JavaScript syntax failed: $($file.Name)"}
}
foreach($file in Get-ChildItem $PSScriptRoot -Filter '*.js'){
 & node $file.FullName;if($LASTEXITCODE -ne 0){throw "JavaScript checks failed: $($file.Name)"}
}
'Local verification passed. Synthetic tests do not establish hosted acceptance. No package or deployment performed.'
