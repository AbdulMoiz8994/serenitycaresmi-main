$ErrorActionPreference = 'Continue'
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName UIAutomationClient
Add-Type -AssemblyName UIAutomationTypes
Add-Type @"
using System;
using System.Runtime.InteropServices;
public class FinWin {
  [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr hWnd);
  [DllImport("user32.dll")] public static extern bool ShowWindowAsync(IntPtr hWnd, int nCmdShow);
  public const int SW_RESTORE = 9;
}
"@

$importProc = Get-Process Postman -ErrorAction SilentlyContinue |
  Where-Object { $_.MainWindowTitle -match 'Import' -and $_.MainWindowHandle -ne 0 } |
  Select-Object -First 1

if (-not $importProc) {
  # Open import on main window
  $main = Get-Process Postman -ErrorAction SilentlyContinue |
    Where-Object { $_.MainWindowHandle -ne 0 } | Select-Object -First 1
  if (-not $main) {
    Start-Process "$env:LOCALAPPDATA\Postman\Postman.exe"
    Start-Sleep 10
    $main = Get-Process Postman -ErrorAction SilentlyContinue |
      Where-Object { $_.MainWindowHandle -ne 0 } | Select-Object -First 1
  }
  [void][FinWin]::SetForegroundWindow($main.MainWindowHandle)
  Start-Sleep 1
  [System.Windows.Forms.SendKeys]::SendWait('^o')
  Start-Sleep 3
  $importProc = Get-Process Postman -ErrorAction SilentlyContinue |
    Where-Object { $_.MainWindowTitle -match 'Import' -and $_.MainWindowHandle -ne 0 } |
    Select-Object -First 1
}

if (-not $importProc) { throw 'Could not find Postman Import window' }

Write-Host ("Using window: " + $importProc.MainWindowTitle + " hwnd=" + $importProc.MainWindowHandle)
[void][FinWin]::ShowWindowAsync($importProc.MainWindowHandle, 9)
[void][FinWin]::SetForegroundWindow($importProc.MainWindowHandle)
Start-Sleep 1

# Prefer file picker from Import UI: try "files" / choose files flow via Ctrl+O inside import, or paste folder
# Many Postman Import modals accept drag OR have a file chooser. Use Link paste for reliability.

$urls = @(
  'http://valoracares.test/_postman_import/Serenitycaresmi_Local.postman_environment.json',
  'http://valoracares.test/_postman_import/Serenitycaresmi_Local_Runtime.postman_environment.json',
  'http://valoracares.test/_postman_import/01_Auth.postman_collection.json',
  'http://valoracares.test/_postman_import/02_Sigma_Import_API.postman_collection.json',
  'http://valoracares.test/_postman_import/03_Payroll_Import_API.postman_collection.json',
  'http://valoracares.test/_postman_import/04_Agent_API.postman_collection.json',
  'http://valoracares.test/_postman_import/05_Mobile_Caregiver_API.postman_collection.json'
)

# Dump UI tree names to help debug
$root = [System.Windows.Automation.AutomationElement]::FromHandle($importProc.MainWindowHandle)
$walker = [System.Windows.Automation.TreeWalker]::ControlViewWalker
function Walk($el, $depth) {
  if ($depth -gt 6) { return }
  try {
    $n = $el.Current.Name
    $t = $el.Current.ControlType.ProgrammaticName
    if ($n) { Write-Host ("  " * $depth + "$t :: $n") }
  } catch {}
  $child = $walker.GetFirstChild($el)
  while ($child -ne $null) {
    Walk $child ($depth + 1)
    $child = $walker.GetNextSibling($child)
  }
}
Write-Host '--- Import UI tree (partial) ---'
Walk $root 0

# Try clicking "Link" tab if present
$cond = New-Object System.Windows.Automation.PropertyCondition([System.Windows.Automation.AutomationElement]::NameProperty, 'Link')
$link = $root.FindFirst([System.Windows.Automation.TreeScope]::Descendants, $cond)
if ($link) {
  Write-Host 'Clicking Link tab'
  try { $link.GetCurrentPattern([System.Windows.Automation.InvokePattern]::Pattern).Invoke() } catch { $link.SetFocus(); [System.Windows.Forms.SendKeys]::SendWait('{ENTER}') }
  Start-Sleep 1
}

# Paste first URL and continue; then Import confirm
$url = $urls[0]
[System.Windows.Forms.Clipboard]::SetText($url)
[System.Windows.Forms.SendKeys]::SendWait('^a')
Start-Sleep -Milliseconds 200
[System.Windows.Forms.SendKeys]::SendWait('^v')
Start-Sleep 1
[System.Windows.Forms.SendKeys]::SendWait('{ENTER}')
Start-Sleep 2

# Click Import confirm buttons
foreach ($name in @('Import','Continue','Import All')) {
  $c = New-Object System.Windows.Automation.PropertyCondition([System.Windows.Automation.AutomationElement]::NameProperty, $name)
  $btn = $root.FindFirst([System.Windows.Automation.TreeScope]::Descendants, $c)
  if ($btn) {
    Write-Host "Clicking $name"
    try { $btn.GetCurrentPattern([System.Windows.Automation.InvokePattern]::Pattern).Invoke() } catch {}
    Start-Sleep 1
  }
}

Write-Host 'First env import attempted. Remaining URLs are on clipboard helper page.'
Write-Host 'Open http://valoracares.test/_postman_import/ and paste each Link.'
