<?php
/** Camera counting panel (js/gc_camera.js, window.GCCam). Used by session.php and index.php. */
?>
                    <!-- Camera counting (gc_camera.js) -->
                    <div id="camPanel" class="gc-cam" style="display:none">
                        <div class="cam-layout">
                            <span><i class="fa fa-th"></i> <b id="camLayoutTxt"></b>
                                <span class="gc-soon" id="camLayoutGuess" style="display:none">Please confirm</span></span>
                            <button type="button" class="btn btn-link btn-sm p-0" id="camLayoutBtn">Change</button>
                        </div>
                        <div id="camLayoutEdit" class="cam-layout-edit" style="display:none">
                            <div class="form-row">
                                <div class="col-12 col-sm-5 mb-2">
                                    <label for="lTray">Tray type</label>
                                    <select class="form-control" id="lTray"></select>
                                </div>
                                <div class="col-4 col-sm-2 mb-2">
                                    <label for="lRows">Rows</label>
                                    <input type="number" class="form-control" id="lRows" min="1" inputmode="numeric">
                                </div>
                                <div class="col-4 col-sm-2 mb-2">
                                    <label for="lCols">Columns</label>
                                    <input type="number" class="form-control" id="lCols" min="1" inputmode="numeric">
                                </div>
                                <div class="col-4 col-sm-3 mb-2 d-flex align-items-end">
                                    <button type="button" class="btn btn-gc btn-block" id="lSave">Save</button>
                                </div>
                            </div>
                            <div class="hint" id="lHint">Count the cavities on the short side (rows) and the long side (columns) once. Saved for everyone.</div>
                        </div>

                        <!-- Upload = gallery / files; capture = phone camera app (used when the live camera cannot open) -->
                        <input type="file" id="camFile" accept="image/*" class="d-none">
                        <input type="file" id="camFileCapture" accept="image/*" capture="environment" class="d-none">

                        <!-- Step 1: live camera -->
                        <div id="camStep1">
                            <div class="cam-live" id="camLive">
                                <video id="camVideo" playsinline muted autoplay></video>
                                <canvas id="camGuide"></canvas>
                                <div class="cam-live-hint" id="camLiveHint"></div>
                            </div>
                            <div class="gc-warn" id="camNoLive" style="display:none"><i class="fa fa-info-circle"></i> <span class="msg"></span></div>
                            <div class="cam-shoot-row">
                                <label for="camFile" class="btn btn-gc-outline cam-side"><i class="fa fa-image"></i><span>Upload photo</span></label>
                                <button type="button" class="cam-shutter" id="camShutter" aria-label="Take photo"><span></span></button>
                                <label for="camFileCapture" class="btn btn-gc cam-side" id="camTakeAlt" style="display:none"><i class="fa fa-camera"></i><span>Take photo</span></label>
                                <button type="button" class="btn btn-gc-outline cam-side" id="camTurnLive"><i class="fa fa-exchange-alt"></i><span>Turn frame</span></button>
                            </div>
                            <div class="hint text-center">Hold the phone straight above the tray, in even light.</div>
                        </div>

                        <!-- Step 2: corners (uploaded photos) -->
                        <div id="camStep2" style="display:none">
                            <div class="cam-step-title">Drag the 4 green dots onto the tray corners</div>
                            <div class="cam-canvas-box"><canvas id="camCorners"></canvas></div>
                            <div class="hint text-center">Yellow lines should fall between the cavities (<span id="camGridTxt"></span>).</div>
                            <div class="cam-btns">
                                <button type="button" class="btn btn-light cam-retake"><i class="fa fa-redo"></i> Retake</button>
                                <button type="button" class="btn btn-light" id="camRotate"><i class="fa fa-exchange-alt"></i> Turn grid</button>
                                <button type="button" class="btn btn-gc cam-main" id="camCount"><i class="fa fa-calculator"></i> Count</button>
                            </div>
                        </div>

                        <!-- Step 3: result, tap to fix -->
                        <div id="camStep3" style="display:none">
                            <div class="cam-counts" id="camCounts"></div>
                            <div class="cam-busy" id="camBusy" style="display:none"></div>
                            <div class="hint text-center mb-1" id="camModelNote"></div>
                            <div class="cam-canvas-box"><canvas id="camResult"></canvas></div>
                            <div class="hint text-center" id="camFlipTxt"></div>
                            <details class="cam-threshold">
                                <summary>Many cavities wrong? Adjust</summary>
                                <label for="camThreshold">Green needed in a cavity: <b id="camThresholdTxt"></b></label>
                                <input type="range" class="custom-range" id="camThreshold" min="1" max="40" step="1">
                                <div class="hint">Left if small seedlings show red. Right if empty cavities show green. Or tap "Fix corners" if the grid is off.</div>
                            </details>
                            <button type="button" class="btn btn-warning btn-block mt-2" id="camConfirmRest" style="display:none"></button>
                            <div class="cam-btns">
                                <button type="button" class="btn btn-light cam-retake"><i class="fa fa-redo"></i> Retake</button>
                                <button type="button" class="btn btn-light" id="camAdjust"><i class="fa fa-crop-alt"></i> Fix corners</button>
                                <button type="button" class="btn btn-gc cam-main" id="camUseNext"><i class="fa fa-camera"></i> Save &amp; scan next tray</button>
                                <button type="button" class="btn btn-gc-outline" id="camUse"><i class="fa fa-check"></i> Save &amp; close</button>
                            </div>
                        </div>
                        <div class="text-center mt-1"><button type="button" class="btn btn-link btn-sm" id="camCancel">Type counts by hand instead</button></div>
                    </div>

