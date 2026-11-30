# Click Postman's Import via UI Automation, then paste local URL.
$ErrorActionPreference = 'Continue'
Add-Type -AssemblyName UIAutomationClient
Add-Type -AssemblyName UIAutomationTypes
Add-Type -AssemblyName System.Windows.Forms

Add-Type @"
using System;
using System.Runtime.InteropServices;
public class UiaWin {
  [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr hWnd);
  [DllImport("user32.dll")] public static extern bool ShowWindowAsync(IntPtr hWnd, int nCmdShow);
  public const int SW_RESTORE = 9;
}
"@

function Get-PostmanWindow {
  Get-Process Postman -ErrorAction SilentlyContinue |
    Where-Object { $_.MainWindowHandle -ne [IntPtr]::Zero -and $_.MainWindowTitle -match 'Postman' } |
    Select-Object -First 1
}

function Find-DescendantsByName($element, [string]$name, [int]$limit = 20) {
  $condition = New-Object System.Windows.Automation.PropertyCondition(
    [System.Windows.Automation.AutomationElement]::NameProperty, $name)
  $collection = $element.FindAll([System.Windows.Automation.TreeScope]::Descendants, $condition)
  $out = @()
  for ($i = 0; $i -lt [Math]::Min($collection.Count, $limit); $i++) {
    $out += $collection.Item($i)
  }
  return $out
}

function Invoke-Click($el) {
  try {
    $inv = $el.GetCurrentPattern([System.Windows.Automation.InvokePattern]::Pattern)
    $inv.Invoke()
    return $true
  } catch {
    try {
      $el.SetFocus()
      [System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
      return $true
    } catch { return $false }
  }
}

$proc = Get-PostmanWindow
if (-not $proc) {
  Start-Process "$env:LOCALAPPDATA\Postman\Postman.exe"
  Start-Sleep 8
  $proc = Get-PostmanWindow
}
if (-not $proc) { throw 'Postman not running' }

[void][UiaWin]::ShowWindowAsync($proc.MainWindowHandle, 9)
[void][UiaWin]::SetForegroundWindow($proc.MainWindowHandle)
Start-Sleep 1

$root = [System.Windows.Automation.AutomationElement]::FromHandle($proc.MainWindowHandle)
Write-Host ("Postman title: " + $root.Current.Name)

$importButtons = Find-DescendantsByName $root 'Import'
Write-Host ("Found Import elements: " + $importButtons.Count)
$clicked = $false
foreach ($b in $importButtons) {
  Write-Host ("Trying Import control type=" + $b.Current.ControlType.ProgrammaticName + " class=" + $b.Current.ClassName)
  if (Invoke-Click $b) { $clicked = $true; break }
}

if (-not $clicked) {
  Write-Host 'Import button click failed; trying Ctrl+O'
  [System.Windows.Forms.SendKeys]::SendWait('^o')
}

Start-Sleep 2

# After Import UI opens, paste a link URL into focused field
$urls = @(
  'http://valoracares.test/_postman_import/Serenitycaresmi_Local.postman_environment.json',
  'http://valoracares.test/_postman_import/Serenitycaresmi_Local_Runtime.postman_environment.json',
  'http://valoracares.test/_postman_import/01_Auth.postman_collection.json',
  'http://valoracares.test/_postman_import/02_Sigma_Import_API.postman_collection.json',
  'http://valoracares.test/_postman_import/03_Payroll_Import_API.postman_collection.json',
  'http://valoracares.test/_postman_import/04_Agent_API.postman_collection.json',
  'http://valoracares.test/_postman_import/05_Mobile_Caregiver_API.postman_collection.json'
)

foreach ($url in $urls) {
  Write-Host "Importing $url"
  [void][UiaWin]::SetForegroundWindow($proc.MainWindowHandle)
  Start-Sleep -Milliseconds 500

  # Re-open import each time
  $importButtons = Find-DescendantsByName $root 'Import'
  foreach ($b in $importButtons) { if (Invoke-Click $b) { break } }
  Start-Sleep 1

  # Paste URL
  [System.Windows.Forms.Clipboard]::SetText($url)
  [System.Windows.Forms.SendKeys]::SendWait('^v')
  Start-Sleep -Milliseconds 400
  [System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
  Start-Sleep 2
  # Confirm Import on review screen
  $confirm = Find-DescendantsByName $root 'Import'
  foreach ($b in $confirm) { if (Invoke-Click $b) { break } }
  Start-Sleep 1
  [System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
  Start-Sleep 1
}

Write-Host 'Done attempting URL imports.'
