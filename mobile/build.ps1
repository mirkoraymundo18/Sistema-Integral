$ErrorActionPreference = 'Stop'
$sdkPath = if ($env:ANDROID_HOME) { $env:ANDROID_HOME } else { "$env:LOCALAPPDATA/Android/Sdk" }
$javaPath = if ($env:JAVA_HOME) { $env:JAVA_HOME } else { 'C:/Program Files/Android/Android Studio/jbr' }
$toolsPath = Join-Path $sdkPath 'build-tools/35.0.0'
$androidJar = Join-Path $sdkPath 'platforms/android-35/android.jar'
if (-not (Test-Path -LiteralPath $androidJar)) { throw 'Configura ANDROID_HOME con el SDK que contiene platforms/android-35/android.jar.' }
$outPath = Join-Path $PSScriptRoot 'build'
New-Item -ItemType Directory -Force -Path "$outPath/classes", "$outPath/dex" | Out-Null
function Invoke-Checked([string] $Program, [string[]] $Arguments) {
    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Error ejecutando $Program" }
}
Invoke-Checked "$javaPath/bin/javac.exe" @('-encoding','UTF-8','-source','8','-target','8','-Xlint:-options','-classpath',$androidJar,'-d',"$outPath/classes", "$PSScriptRoot/src/pe/leidy/trabajador/MainActivity.java")
Invoke-Checked "$javaPath/bin/jar.exe" @('cf',"$outPath/classes.jar",'-C',"$outPath/classes",'.')
$env:JAVA_HOME = $javaPath
Invoke-Checked "$toolsPath/d8.bat" @('--lib',$androidJar,'--min-api','26','--output',"$outPath/dex", "$outPath/classes.jar")
Invoke-Checked "$toolsPath/aapt2.exe" @('link','-o',"$outPath/unsigned.apk",'--manifest',"$PSScriptRoot/AndroidManifest.xml",'-I',$androidJar,'--version-code','2','--version-name','0.2.0')
Invoke-Checked "$javaPath/bin/jar.exe" @('uf',"$outPath/unsigned.apk",'-C',"$outPath/dex",'classes.dex')
Invoke-Checked "$toolsPath/zipalign.exe" @('-f','4',"$outPath/unsigned.apk", "$outPath/aligned.apk")
$keyPath = "$outPath/demo.jks"
if (-not (Test-Path -LiteralPath $keyPath)) {
    Invoke-Checked "$javaPath/bin/keytool.exe" @('-genkeypair','-keystore',$keyPath,'-storepass','android','-keypass','android','-alias','demo','-dname','CN=Leidy Demo','-keyalg','RSA','-validity','3650')
}
Invoke-Checked "$toolsPath/apksigner.bat" @('sign','--ks',$keyPath,'--ks-pass','pass:android','--key-pass','pass:android','--out',"$outPath/leidy-trabajador-demo.apk", "$outPath/aligned.apk")
Invoke-Checked "$toolsPath/apksigner.bat" @('verify',"$outPath/leidy-trabajador-demo.apk")
Write-Output "APK: $outPath/leidy-trabajador-demo.apk"
