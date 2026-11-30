# Automate Postman desktop Import for Valora collections + environments.
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Windows.Forms
Add-Type @"
using System;
using System.Runtime.InteropServices;
public class PostmanWin {
  [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr hWnd);
  [DllImport("user32.dll")] public static extern bool ShowWindowAsync(IntPtr hWnd, int nCmdShow);
  [DllImport("user32.dll")] public static extern bool IsIconic(IntPtr hWnd);
  public const int SW_RESTORE = 9;
}
"@

$postmanExe = Join-Path $env:LOCALAPPDATA 'Postman\Postman.exe'
$importDir = 'c:\laragon\www\valoracares\docs\postman'
$files = @(
  (Join-Path $importDir '01_Auth.postman_collection.json'),
  (Join-Path $importDir '02_Sigma_Import_API.postman_collection.json'),
  (Join-Path $importDir '03_Payroll_Import_API.postman_collection.json'),
  (Join-Path $importDir '04_Agent_API.postman_collection.json'),
  (Join-Path $importDir '05_Mobile_Caregiver_API.postman_collection.json'),
  (Join-Path $importDir 'environments\Serenitycaresmi_Local.postman_environment.json'),
  (Join-Path $importDir 'environments\Serenitycaresmi_Local_Runtime.postman_environment.json')
)

foreach ($f in $files) {
  if (-not (Test-Path $f)) { throw "Missing file: $f" }
}

# Ensure Postman is running
$proc = Get-Process Postman -ErrorAction SilentlyContinue | Where-Object { $_.MainWindowHandle -ne 0 } | Select-Object -First 1
if (-not $proc) {
  Start-Process $postmanExe
  Start-Sleep -Seconds 8
  $proc = Get-Process Postman -ErrorAction SilentlyContinue | Where-Object { $_.MainWindowHandle -ne 0 } | Select-Object -First 1
}
if (-not $proc) { throw 'Postman window not found' }

function Focus-Postman {
  param($p)
  if ([PostmanWin]::IsIconic($p.MainWindowHandle)) {
    [void][PostmanWin]::ShowWindowAsync($p.MainWindowHandle, [PostmanWin]::SW_RESTORE)
  }
  [void][PostmanWin]::SetForegroundWindow($p.MainWindowHandle)
  Start-Sleep -Milliseconds 400
}

Focus-Postman $proc

# Open Import: recent Postman uses Ctrl+O for Import in many builds
[System.Windows.Forms.SendKeys]::SendWait('^o')
Start-Sleep -Seconds 2

# File Open dialog — go to folder and multi-select
# Alt+D focuses address bar in common file dialogs
[System.Windows.Forms.SendKeys]::SendWait('%d')
Start-Sleep -Milliseconds 300
[System.Windows.Forms.SendKeys]::SendWait('c:\laragon\www\valoracares\docs\postman')
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep -Seconds 1

# Filename box: type relative patterns. Use quoted multi-file open.
[System.Windows.Forms.SendKeys]::SendWait('%n')
Start-Sleep -Milliseconds 300
$fileList = @(
  '"01_Auth.postman_collection.json"',
  '"02_Sigma_Import_API.postman_collection.json"',
  '"03_Payroll_Import_API.postman_collection.json"',
  '"04_Agent_API.postman_collection.json"',
  '"05_Mobile_Caregiver_API.postman_collection.json"'
) -join ' '
[System.Windows.Forms.SendKeys]::SendWait($fileList)
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep -Seconds 3

# Confirm Import button if present (Alt+I often maps to Import on the review screen)
[System.Windows.Forms.SendKeys]::SendWait('%i')
Start-Sleep -Seconds 2
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep -Seconds 2

# Import environments from environments subfolder
Focus-Postman $proc
[System.Windows.Forms.SendKeys]::SendWait('^o')
Start-Sleep -Seconds 2
[System.Windows.Forms.SendKeys]::SendWait('%d')
Start-Sleep -Milliseconds 300
[System.Windows.Forms.SendKeys]::SendWait('c:\laragon\www\valoracares\docs\postman\environments')
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep -Seconds 1
[System.Windows.Forms.SendKeys]::SendWait('%n')
Start-Sleep -Milliseconds 300
[System.Windows.Forms.SendKeys]::SendWait('"Serenitycaresmi_Local.postman_environment.json" "Serenitycaresmi_Local_Runtime.postman_environment.json"')
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep -Seconds 3
[System.Windows.Forms.SendKeys]::SendWait('%i')
Start-Sleep -Seconds 1
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')

Write-Host 'Import keystrokes sent. Check Postman Collections + Environments for Valora items.'
